<?php

namespace App\Http\Controllers\API\Church;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\CellGroup;
use App\Models\CellReport;
use App\Services\CellReports;
use App\Services\SmsBroadcaster;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * My Cell Report (leaders fill the cell meeting report) and
 * Administration > Cell Reports (who reported and who didn't).
 */
class CellReportController extends Controller
{
    use ScopesChurches;

    public function __construct(private CellReports $reports)
    {
    }

    /** My Cell Report: the form plus my cells' recent reports. */
    public function mine(Request $request)
    {
        $user = Auth::user();
        $cells = $this->reports->cellsLedBy($user);
        // Pastors / Cell Reports users may fill for a cell of theirs (?cell=).
        if ($request->filled('cell') && !$cells->contains('id', (int) $request->cell)) {
            $extra = CellGroup::with('church:id,name')->find((int) $request->cell);
            if ($extra && $this->reports->canSubmit($user, $extra)) {
                $cells->push($extra);
            }
        }
        $recent = CellReport::with('cell:id,name', 'submitter:id,first_name,last_name')
            ->whereIn('cell_group_id', $cells->pluck('id'))
            ->orderByDesc('meeting_date')->limit(30)->get();

        return view('portal.cells.reports-mine', [
            'cells' => $cells,
            'selectedCell' => (int) ($request->cell ?: optional($cells->first())->id),
            'recent' => $recent,
            'report' => null,
            'canEdit' => fn ($r) => $this->reports->canEdit($user, $r),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['cell_group_id' => 'required|integer|exists:cell_groups,id'] + CellReports::rules(), CellReports::messages());
        $cell = CellGroup::findOrFail($data['cell_group_id']);
        abort_unless($this->reports->canSubmit(Auth::user(), $cell), 403, 'You do not lead this cell.');
        $report = $this->reports->save($cell, $data, $request->file('attachment'), Auth::user());

        return redirect()->route('cell-reports.mine', ['cell' => $cell->id])
            ->with('success', 'Thank you! The ' . $report->typeLabel() . ' report of ' . $cell->name . ' for ' . $report->meeting_date->format('d M Y') . ' was sent.');
    }

    public function edit(CellReport $report)
    {
        abort_unless($this->reports->canEdit(Auth::user(), $report), 403, 'This report can no longer be changed (ask your pastor).');
        $cells = collect([$report->cell->load('church:id,name')]);

        return view('portal.cells.reports-mine', [
            'cells' => $cells,
            'selectedCell' => $report->cell_group_id,
            'recent' => collect(),
            'report' => $report,
            'canEdit' => fn ($r) => true,
        ]);
    }

    public function update(Request $request, CellReport $report)
    {
        abort_unless($this->reports->canEdit(Auth::user(), $report), 403, 'This report can no longer be changed (ask your pastor).');
        $data = $request->validate(CellReports::rules($report), CellReports::messages());
        $this->reports->save($report->cell, $data, $request->file('attachment'), Auth::user(), $report);

        return redirect()->route('cell-reports.show', $report)->with('success', 'Report saved.');
    }

    public function show(CellReport $report)
    {
        abort_unless($this->reports->canView(Auth::user(), $report), 403);
        $report->load('cell', 'church', 'submitter');

        return view('portal.cells.report-show', ['report' => $report, 'canEdit' => $this->reports->canEdit(Auth::user(), $report)]);
    }

    public function attachment(CellReport $report)
    {
        abort_unless($this->reports->canView(Auth::user(), $report) && $report->attachment_path, 404);
        abort_unless(Storage::disk('local')->exists($report->attachment_path), 404, 'The file is missing.');

        return Storage::disk('local')->download($report->attachment_path, $report->attachment_name ?: basename($report->attachment_path));
    }

    /** Administration > Cell Reports: every cell, submitted or not, for the period. */
    public function index(Request $request)
    {
        $period = $request->get('period', 'week');
        [$from, $to, $label] = CellReports::period($period, $request->get('from'), $request->get('to'));
        $type = array_key_exists($request->get('type'), CellReport::TYPES) ? $request->get('type') : null;
        $churches = $this->visibleChurches();
        $churchId = $request->filled('church') && $churches->contains('id', (int) $request->church) ? (int) $request->church : null;
        $overview = $this->reports->overview(Auth::user(), $from, $to, $churchId, $type);
        $show = in_array($request->get('show'), ['missing', 'submitted'], true) ? $request->get('show') : null;
        $rows = $overview['rows']->when($show, fn ($c) => $c->filter(fn ($r) => $show === 'missing' ? $r['reports']->isEmpty() : $r['reports']->isNotEmpty())->values());

        if ($request->get('export') === 'csv') {
            return $this->csv($overview['rows'], $from, $to);
        }

        return view('portal.cells.reports-index', [
            'rows' => $rows,
            'totals' => $overview['totals'],
            'churches' => $churches,
            'period' => $period,
            'periodLabel' => $label,
            'periods' => CellReports::periodOptions(),
            'from' => $from,
            'to' => $to,
            'type' => $type,
            'show' => $show,
        ]);
    }

    /** SMS to leaders of cells that have no report in the period. */
    public function remind(Request $request, SmsBroadcaster $broadcaster)
    {
        $data = $request->validate([
            'period' => 'nullable|string', 'from' => 'nullable|date', 'to' => 'nullable|date', 'church' => 'nullable|integer',
            'message' => 'required|string|max:612',
        ]);
        [$from, $to, $label] = CellReports::period($data['period'] ?? 'week', $data['from'] ?? null, $data['to'] ?? null);
        $churchId = !empty($data['church']) && $this->visibleChurches()->contains('id', (int) $data['church']) ? (int) $data['church'] : null;
        $rows = $this->reports->overview(Auth::user(), $from, $to, $churchId)['rows']->filter(fn ($r) => $r['reports']->isEmpty());

        $seen = [];
        $people = collect();
        foreach ($rows as $r) {
            foreach ($r['leaders'] as $m) {
                $phone = SmsService::normalisePhone($m->phone);
                if ($phone && !isset($seen[$phone])) {
                    $seen[$phone] = true;
                    $people->push(['member_id' => $m->id, 'first_name' => trim((string) $m->first_name), 'name' => trim($m->first_name . ' ' . $m->last_name), 'phone' => $phone, 'cell' => $r['cell']->name]);
                }
            }
        }
        if ($people->isEmpty()) {
            return back()->withErrors(['message' => 'No leader with a phone number among the cells that have not reported.']);
        }
        $message = str_replace('{period}', mb_strtolower($label), trim($data['message']));
        $broadcast = $broadcaster->create(Auth::id(), $churchId, ['kind' => 'cell_report_reminder', 'label' => 'Cell report reminder - ' . $label . ' (' . $people->count() . ' leaders)'], $message, $people);

        return redirect()->route('general-sms.show', $broadcast)->with('success', 'Reminder is being sent to ' . $people->count() . ' cell leaders.');
    }

    private function csv($rows, $from, $to)
    {
        $name = 'cell-reports-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            $head = ['Cell', 'Church', 'Leader(s)', 'Status', 'Meeting date', 'Meeting type', 'Time'];
            foreach (CellReport::GROUPS as $g => $gl) {
                foreach (CellReport::PARTS as $p => $pl) {
                    $head[] = $gl . ' - ' . $pl;
                }
                $head[] = $gl . ' - Total';
            }
            fputcsv($out, array_merge($head, ['Midweek service', 'Sunday service', 'Offering', 'Testimonies', 'Submitted by']));
            foreach ($rows as $r) {
                $base = [$r['cell']->name, optional($r['cell']->church)->name, $r['leaders']->map(fn ($m) => trim($m->first_name . ' ' . $m->last_name))->implode(', ')];
                if ($r['reports']->isEmpty()) {
                    fputcsv($out, array_merge($base, ['NOT SUBMITTED']));
                    continue;
                }
                foreach ($r['reports'] as $rep) {
                    $line = array_merge($base, ['Submitted', $rep->meeting_date->toDateString(), $rep->typeLabel(), substr((string) $rep->meeting_time, 0, 5)]);
                    foreach (array_keys(CellReport::GROUPS) as $g) {
                        foreach (array_keys(CellReport::PARTS) as $p) {
                            $line[] = $rep->{$g . '_' . $p};
                        }
                        $line[] = $rep->total($g);
                    }
                    fputcsv($out, array_merge($line, [$rep->midweek_attendance, $rep->sunday_attendance, $rep->offering, $rep->testimonies, trim(optional($rep->submitter)->first_name . ' ' . optional($rep->submitter)->last_name)]));
                }
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}

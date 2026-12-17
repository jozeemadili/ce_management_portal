<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\CellGroup;
use App\Models\CellReport;
use App\Services\CellReports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** App: My Cell Report (leaders) and Cell Reports overview (pastors). */
class CellReportController extends Controller
{
    use ScopesChurches;

    public function __construct(private CellReports $reports)
    {
    }

    /** Cells I can report for, the form fields, and my cells' recent reports. */
    public function mine()
    {
        $user = Auth::user();
        $cells = $this->reports->cellsLedBy($user);
        $recent = CellReport::with('cell:id,name', 'church:id,name', 'submitter:id,first_name,last_name')
            ->whereIn('cell_group_id', $cells->pluck('id'))->orderByDesc('meeting_date')->limit(30)->get();

        return response()->json([
            'cells' => $cells->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'church' => optional($c->church)->name])->values(),
            'types' => CellReport::TYPES,
            'groups' => CellReport::GROUPS,
            'parts' => CellReport::PARTS,
            'attachment_types' => explode(',', CellReport::ATTACHMENT_TYPES),
            'leader_edit_days' => CellReports::LEADER_EDIT_DAYS,
            'reports' => $recent->map(fn ($r) => $r->toPayload() + ['can_edit' => $this->reports->canEdit($user, $r)])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['cell_group_id' => 'required|integer|exists:cell_groups,id'] + CellReports::rules(), CellReports::messages());
        $cell = CellGroup::findOrFail($data['cell_group_id']);
        abort_unless($this->reports->canSubmit(Auth::user(), $cell), 403, 'You do not lead this cell.');
        $report = $this->reports->save($cell, $data, $request->file('attachment'), Auth::user());

        return response()->json(['message' => 'Thank you! The report of ' . $cell->name . ' was sent.', 'report' => $report->load('cell', 'church', 'submitter')->toPayload()], 201);
    }

    public function show(CellReport $report)
    {
        abort_unless($this->reports->canView(Auth::user(), $report), 403);

        return response()->json($report->load('cell', 'church', 'submitter')->toPayload() + ['can_edit' => $this->reports->canEdit(Auth::user(), $report)]);
    }

    /** POST (multipart friendly) cell-reports/{id}. */
    public function update(Request $request, CellReport $report)
    {
        abort_unless($this->reports->canEdit(Auth::user(), $report), 403, 'This report can no longer be changed (ask your pastor).');
        $data = $request->validate(CellReports::rules($report), CellReports::messages());
        $this->reports->save($report->cell, $data, $request->file('attachment'), Auth::user(), $report);

        return response()->json(['message' => 'Report saved.', 'report' => $report->fresh()->load('cell', 'church', 'submitter')->toPayload()]);
    }

    /** Pastors: every cell, reported or not, for the period. */
    public function overview(Request $request)
    {
        $period = $request->get('period', 'week');
        [$from, $to, $label] = CellReports::period($period, $request->get('from'), $request->get('to'));
        $churches = $this->visibleChurches();
        $churchId = $request->filled('church') && $churches->contains('id', (int) $request->church) ? (int) $request->church : null;
        $o = $this->reports->overview(Auth::user(), $from, $to, $churchId);

        return response()->json([
            'period' => $label,
            'periods' => CellReports::periodOptions(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'churches' => $churches->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'totals' => $o['totals'],
            'cells' => $o['rows']->map(fn ($r) => [
                'id' => $r['cell']->id,
                'name' => $r['cell']->name,
                'church' => optional($r['cell']->church)->name,
                'leaders' => $r['leaders']->map(fn ($m) => ['name' => trim($m->first_name . ' ' . $m->last_name), 'phone' => $m->phone])->values(),
                'reported' => $r['reports']->isNotEmpty(),
                'reports' => $r['reports']->map(fn ($rep) => [
                    'id' => $rep->id,
                    'meeting_date' => $rep->meeting_date->toDateString(),
                    'meeting_type_label' => $rep->typeLabel(),
                    'attendance' => $rep->total('attendance'),
                    'first_timers' => $rep->total('first_timers'),
                    'new_converts' => $rep->total('new_converts'),
                    'offering' => (float) $rep->offering,
                ])->values(),
            ])->values(),
        ]);
    }
}

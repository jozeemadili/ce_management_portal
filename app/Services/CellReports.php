<?php

namespace App\Services;

use App\Models\CellGroup;
use App\Models\CellReport;
use App\Models\ProgramAuditLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Cell reports: leaders (and assistants) fill a report per cell meeting;
 * pastors see which cells reported and which didn't.
 */
class CellReports
{
    public const LEADER_ROLES = ['CELL_LEADER', 'ASSISTANT_CELL_LEADER'];

    /** Days after the meeting during which a leader may still edit the report. */
    public const LEADER_EDIT_DAYS = 14;

    /** Access Control permission: submit and view the report of the cell(s) I belong to. */
    public const SUBMIT_PERMISSION = 'summary.cell_report_submit';

    /**
     * Cells the user sends reports for: the cells they lead (or assist),
     * automatically; with the "Submit cell report" permission (Access
     * Control), also every cell they are a member of.
     */
    public function cellsLedBy(User $user): Collection
    {
        $member = $user->member;
        if (!$member) {
            return collect();
        }
        $anyRole = $user->role !== 'ADMIN' && app(MenuAccess::class)->can($user, self::SUBMIT_PERMISSION);

        return CellGroup::with('church:id,name')
            ->whereHas('members', fn ($q) => $q->where('members.id', $member->id)
                ->when(!$anyRole, fn ($q2) => $q2->whereIn('cell_group_members.role', self::LEADER_ROLES)))
            ->orderBy('name')->get();
    }

    /** Cells the user can see reports of: those in their churches (ADMIN: all). */
    public function cellsInScope(User $user, ?int $churchId = null): Collection
    {
        $ids = $user->role === 'ADMIN' ? null : app(ChurchScope::class)->ids($user);

        return CellGroup::with(['church:id,name', 'members' => fn ($q) => $q->whereIn('cell_group_members.role', self::LEADER_ROLES)->select('members.id', 'first_name', 'last_name', 'phone', 'user_id')])
            ->when($ids !== null, fn ($q) => $q->whereIn('church_id', $ids ?: [0]))
            ->when($churchId, fn ($q) => $q->where('church_id', $churchId))
            ->orderBy('name')->get();
    }

    public function leads(User $user, CellGroup $cell): bool
    {
        return $this->cellsLedBy($user)->contains('id', $cell->id);
    }

    /** Leaders of the cell; pastors / Cell Reports users of its church; ADMIN. */
    public function canSubmit(User $user, CellGroup $cell): bool
    {
        return $this->leads($user, $cell) || $this->canManage($user, $cell);
    }

    public function canManage(User $user, CellGroup $cell): bool
    {
        return $user->role === 'ADMIN'
            || (app(MenuAccess::class)->can($user, 'church_setup.cell_reports') && app(ChurchScope::class)->sees((int) $cell->church_id, $user));
    }

    public function canEdit(User $user, CellReport $report): bool
    {
        $cell = $report->cell;
        if (!$cell) {
            return false;
        }
        if ($this->canManage($user, $cell)) {
            return true;
        }

        return $this->leads($user, $cell) && $report->meeting_date->gte(Carbon::today()->subDays(self::LEADER_EDIT_DAYS));
    }

    public function canView(User $user, CellReport $report): bool
    {
        return $report->cell && ($this->leads($user, $report->cell) || $this->canManage($user, $report->cell));
    }

    public static function rules(?CellReport $report = null, ?int $cellId = null): array
    {
        $rules = [
            'meeting_type' => ['required', Rule::in(array_keys(CellReport::TYPES))],
            'meeting_type_other' => 'nullable|required_if:meeting_type,other|string|max:100',
            'meeting_date' => 'required|date|before_or_equal:today|after:' . Carbon::today()->subYears(2)->toDateString(),
            'meeting_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:00)?$/'],
            'midweek_attendance' => 'required|integer|min:0|max:100000',
            'sunday_attendance' => 'nullable|integer|min:0|max:100000',
            'testimonies' => 'nullable|string|max:5000',
            'offering' => 'required|numeric|min:0|max:1000000000',
            'attachment' => 'nullable|file|max:5120|mimes:' . CellReport::ATTACHMENT_TYPES,
        ];
        foreach (array_keys(CellReport::GROUPS) as $g) {
            foreach (array_keys(CellReport::PARTS) as $p) {
                $rules[$g . '_' . $p] = 'required|integer|min:0|max:100000';
            }
        }

        return $rules;
    }

    public static function messages(): array
    {
        return [
            'meeting_type_other.required_if' => 'Say what kind of meeting it was.',
            'meeting_time.regex' => 'Give the time of the meeting, e.g. 18:00.',
            'attachment.max' => 'The file can be at most 5 MB.',
            'attachment.mimes' => 'The file must be CSV, TXT, PDF, Excel, ZIP, JPG, PNG, GIF or DOCX.',
        ];
    }

    /** Creates or updates the report (one per cell, date and meeting type). */
    public function save(CellGroup $cell, array $data, ?UploadedFile $file, User $user, ?CellReport $report = null): CellReport
    {
        $duplicate = CellReport::where('cell_group_id', $cell->id)
            ->whereDate('meeting_date', $data['meeting_date'])->where('meeting_type', $data['meeting_type'])
            ->when($report, fn ($q) => $q->where('id', '!=', $report->id))->first();
        if ($duplicate) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'meeting_date' => 'A ' . CellReport::TYPES[$data['meeting_type']] . ' report for ' . $cell->name . ' on ' . Carbon::parse($data['meeting_date'])->format('d M Y') . ' was already sent. Edit that one instead.',
            ]);
        }

        $fields = collect($data)->only(array_merge(
            ['meeting_type', 'meeting_type_other', 'meeting_date', 'meeting_time', 'midweek_attendance', 'sunday_attendance', 'testimonies', 'offering'],
            collect(CellReport::GROUPS)->keys()->crossJoin(array_keys(CellReport::PARTS))->map(fn ($x) => $x[0] . '_' . $x[1])->all()
        ))->all();
        if (($fields['meeting_type'] ?? null) !== 'other') {
            $fields['meeting_type_other'] = null;
        }
        $fields['meeting_time'] = substr($fields['meeting_time'], 0, 5);

        if ($file) {
            $fields['attachment_path'] = $file->store('cell-reports/' . now()->format('Y/m'), 'local');
            $fields['attachment_name'] = mb_substr($file->getClientOriginalName(), 0, 250);
            if ($report && $report->attachment_path) {
                Storage::disk('local')->delete($report->attachment_path);
            }
        }

        if ($report) {
            $old = $report->only(array_keys($fields));
            $report->update($fields + ['updated_by' => $user->id]);
            ProgramAuditLog::record('cell_report.updated', $report, $old, $fields);
        } else {
            $report = CellReport::create($fields + ['cell_group_id' => $cell->id, 'church_id' => $cell->church_id, 'submitted_by' => $user->id]);
            ProgramAuditLog::record('cell_report.submitted', $report, null, ['cell' => $cell->id, 'date' => $fields['meeting_date']]);
        }

        return $report;
    }

    /**
     * Period choices for the reports page: weeks first (cells meet weekly),
     * then months and the ministry years.
     */
    public static function period(?string $period, ?string $from = null, ?string $to = null): array
    {
        $today = Carbon::today();

        return match ($period ?: 'week') {
            'week' => [$today->copy()->startOfWeek(), $today->copy()->endOfWeek(), 'This week'],
            'last_week' => [$today->copy()->subWeek()->startOfWeek(), $today->copy()->subWeek()->endOfWeek(), 'Last week'],
            'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth(), 'This month'],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth(), 'Last month'],
            'custom' => [Carbon::parse($from ?: $today->copy()->startOfWeek()), Carbon::parse($to ?: $today), 'Chosen dates'],
            default => (function () use ($period) {
                [$f, $t, $label] = SoulStats::period($period);

                return $f ? [Carbon::parse($f), Carbon::parse($t), $label] : [Carbon::create(2000), Carbon::today(), 'All time'];
            })(),
        };
    }

    public static function periodOptions(): array
    {
        $soul = SoulStats::periodOptions(false);
        unset($soul['today'], $soul['week'], $soul['month'], $soul['year']);

        return ['week' => 'This week', 'last_week' => 'Last week', 'month' => 'This month', 'last_month' => 'Last month'] + $soul + ['custom' => 'Choose dates...'];
    }

    /**
     * Every cell in scope with its reports in the period.
     *
     * @return array{rows: Collection, totals: array}
     */
    public function overview(User $user, Carbon $from, Carbon $to, ?int $churchId = null, ?string $type = null): array
    {
        $cells = $this->cellsInScope($user, $churchId);
        $reports = CellReport::with('submitter:id,first_name,last_name')
            ->whereIn('cell_group_id', $cells->pluck('id'))
            ->whereBetween('meeting_date', [$from->toDateString(), $to->toDateString()])
            ->when($type, fn ($q) => $q->where('meeting_type', $type))
            ->orderByDesc('meeting_date')->get()->groupBy('cell_group_id');

        $rows = $cells->map(fn ($cell) => [
            'cell' => $cell,
            'leaders' => $cell->members,
            'reports' => $reports->get($cell->id, collect()),
        ])->sortBy(fn ($r) => ($r['reports']->isEmpty() ? '0' : '1') . mb_strtolower($r['cell']->name))->values();

        $all = $reports->flatten(1);
        $totals = [
            'cells' => $cells->count(),
            'submitted' => $rows->filter(fn ($r) => $r['reports']->isNotEmpty())->count(),
            'reports' => $all->count(),
            'offering' => (float) $all->sum('offering'),
            'midweek' => (int) $all->sum('midweek_attendance'),
            'sunday' => (int) $all->sum('sunday_attendance'),
        ];
        foreach (array_keys(CellReport::GROUPS) as $g) {
            foreach (array_keys(CellReport::PARTS) as $p) {
                $totals[$g][$p] = (int) $all->sum($g . '_' . $p);
            }
            $totals[$g]['total'] = array_sum($totals[$g]);
        }
        $totals['missing'] = $totals['cells'] - $totals['submitted'];

        return ['rows' => $rows, 'totals' => $totals];
    }
}

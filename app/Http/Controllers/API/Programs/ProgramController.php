<?php

namespace App\Http\Controllers\API\Programs;

use App\Exports\ProgramsExport;
use App\Http\Controllers\Concerns\AuthorizesPrograms;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\CellGroup;
use App\Models\Department;
use App\Models\MemberDesignation;
use App\Models\Program;
use App\Models\ProgramAuditLog;
use App\Models\ProgramOccurrence;
use App\Models\ProgramRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class ProgramController extends Controller
{
    use AuthorizesPrograms;

    /**
     * Churches visible to the current user (their church + sub-churches, or
     * all churches if root / a pure ADMIN account with no member record).
     */
    private function scopedChurchIds()
    {
        // One rule everywhere (App\Services\ChurchScope): super admin = no limit;
        // a pastor / head of a church = that church and all churches under it;
        // anyone else = their own church only.
        if (Auth::user()->role === 'ADMIN') {
            return null;
        }

        return collect(app(\App\Services\ChurchScope::class)->ids());
    }

    private function scopedProgramsQuery(Request $request)
    {
        $churchIds = $this->scopedChurchIds();

        $query = Program::with(['church', 'churches', 'department', 'cellGroup', 'creator', 'sessions', 'designationPrices'])->withCount(['registrations', 'attendances']);

        if (!is_null($churchIds)) {
            $query->where(function ($q) use ($churchIds) {
                $q->where('scope', 'global')->orWhereIn('church_id', $churchIds)
                    ->orWhereHas('churches', fn ($c) => $c->whereIn('churches.id', $churchIds));
            });
        }

        if ($request->filled('q')) {
            $query->where('name', 'like', '%' . $request->q . '%');
        }

        if ($request->filled('classification')) {
            $query->where('classification', $request->classification);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('access_type')) {
            $query->where('access_type', $request->access_type);
        }

        return $query->orderByDesc('id');
    }

    public function index(Request $request)
    {
        $this->authorizeProgram('PROGRAMS_VIEW');

        $programs = $this->scopedProgramsQuery($request)->paginate(12)->withQueryString();

        $churchIds = $this->scopedChurchIds();
        $churches = is_null($churchIds)
            ? Church::orderBy('name')->get()
            : Church::whereIn('id', $churchIds)->orderBy('name')->get();

        $departments = is_null($churchIds)
            ? Department::orderBy('name')->get()
            : Department::whereIn('church_id', $churchIds)->orderBy('name')->get();

        $cellGroups = is_null($churchIds)
            ? CellGroup::orderBy('name')->get()
            : CellGroup::whereIn('church_id', $churchIds)->orderBy('name')->get();

        $allPrograms = $this->scopedProgramsQuery($request)->get();

        $stats = [
            'total' => $allPrograms->count(),
            'active' => $allPrograms->where('status', 'active')->count(),
            'recurring' => $allPrograms->where('classification', 'recurring')->count(),
            'special' => $allPrograms->where('classification', 'special')->count(),
        ];

        $designations = MemberDesignation::orderBy('id')->get();

        return view('portal.programs.index', compact('programs', 'churches', 'departments', 'cellGroups', 'stats', 'designations'));
    }

    public function store(Request $request)
    {
        $this->authorizeProgram('PROGRAMS_CREATE');

        [$data, $sessions, $prices, $churchIds] = $this->validateProgram($request);
        $data['created_by'] = Auth::id();

        if ($request->hasFile('banner')) {
            $data['banner_path'] = $request->file('banner')->store('program-banners', 'public');
        }

        $program = Program::create($data);
        $program->churches()->sync($churchIds);
        $this->syncSessions($program, $sessions);
        $this->syncPrices($program, $prices);

        // Special (one-off) programs get exactly one occurrence up front,
        // matching their start date - recurring programs generate occurrences
        // on demand when attendance is first captured for a given date.
        if ($program->classification === 'special' && $program->start_date) {
            $program->occurrenceForDate($program->start_date->format('Y-m-d'));
        }

        ProgramAuditLog::record('program.created', $program, null, $program->toArray());

        return back()->with('success', 'Program created successfully.');
    }

    public function update(Request $request, Program $program)
    {
        $this->authorizeProgram('PROGRAMS_EDIT');

        [$data, $sessions, $prices, $churchIds] = $this->validateProgram($request);
        $old = $program->toArray();

        if ($request->hasFile('banner')) {
            if ($program->banner_path) {
                Storage::disk('public')->delete($program->banner_path);
            }
            $data['banner_path'] = $request->file('banner')->store('program-banners', 'public');
        }

        $program->update($data);
        $program->churches()->sync($churchIds);
        $this->syncSessions($program, $sessions);
        $this->syncPrices($program, $prices);

        ProgramAuditLog::record('program.updated', $program, $old, $program->fresh()->toArray());

        return back()->with('success', 'Program updated successfully.');
    }

    /**
     * @return array{0: array, 1: array, 2: array, 3: array} program attributes, sessions, designation prices, church ids
     */
    private function validateProgram(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'required|in:service,meeting,program,event,course,crusade,conference,cell_meeting,other',
            'classification' => 'required|in:recurring,special',
            'scope' => 'required|in:global,church,department,cell',
            'church_id' => 'nullable|exists:churches,id',
            'church_ids' => 'nullable|array',
            'church_ids.*' => 'integer|exists:churches,id',
            'department_id' => 'nullable|exists:departments,id',
            'cell_group_id' => 'nullable|exists:cell_groups,id',
            'organizer' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:30',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'sessions' => 'required|array|min:1',
            'sessions.*.id' => 'nullable|integer',
            'sessions.*.name' => 'required|string|max:100',
            'sessions.*.start_time' => 'required|date_format:H:i',
            'sessions.*.end_time' => 'required|date_format:H:i',
            'prices' => 'nullable|array',
            'prices.*' => 'nullable|numeric|min:0',
            'recurrence_frequency' => 'nullable|in:daily,weekly,monthly,custom',
            'recurrence_days' => 'nullable|array',
            'access_type' => 'required|in:free,paid',
            'currency' => 'nullable|string|max:10',
            'status' => 'required|in:draft,active,completed,cancelled',
            'banner' => 'nullable|image|max:4096',
        ]);

        $data['currency'] = $data['currency'] ?? 'TZS';

        // Sessions: each ends after it starts, and none overlap.
        $sessions = collect($data['sessions'])->values()->map(fn ($s, $i) => [
            'id' => $s['id'] ?? null,
            'name' => trim($s['name']),
            'start_time' => $s['start_time'],
            'end_time' => $s['end_time'],
            'sort_order' => $i,
        ])->sortBy('start_time')->values();

        foreach ($sessions as $i => $session) {
            if ($session['end_time'] <= $session['start_time']) {
                throw ValidationException::withMessages(['sessions' => "\"{$session['name']}\" must end after it starts."]);
            }
            $previous = $sessions[$i - 1] ?? null;
            if ($previous && $session['start_time'] < $previous['end_time']) {
                throw ValidationException::withMessages(['sessions' => "\"{$session['name']}\" overlaps \"{$previous['name']}\"."]);
            }
        }

        // Program start/end time mirror the first session's start and the
        // last session's end, for screens that show a single time.
        $data['start_time'] = $sessions->first()['start_time'];
        $data['end_time'] = $sessions->max('end_time');

        // Paid programs: a price for every member designation (0 allowed).
        $prices = [];
        if ($data['access_type'] === 'paid') {
            foreach (MemberDesignation::orderBy('id')->get() as $designation) {
                $amount = $data['prices'][$designation->id] ?? null;
                if ($amount === null || $amount === '') {
                    throw ValidationException::withMessages(['prices' => 'Enter a price for every group (use 0 for free) - missing: ' . ucwords($designation->name) . '.']);
                }
                $prices[$designation->id] = (float) $amount;
            }
        }
        $data['registration_fee'] = $prices ? max($prices) : 0;
        unset($data['sessions'], $data['prices']);
        // Church scope: one or more churches hold it together; church_id
        // keeps the first as the main church.
        $churchIds = $data['scope'] === 'church'
            ? collect($data['church_ids'] ?? [])->push($data['church_id'] ?? null)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all()
            : [];
        if ($data['scope'] === 'church' && !$churchIds) {
            throw ValidationException::withMessages(['church_ids' => 'Choose at least one church for a church program.']);
        }
        $data['church_id'] = $churchIds[0] ?? null;
        unset($data['church_ids']);
        $data['department_id'] = $data['scope'] === 'department' ? $data['department_id'] : null;
        $data['cell_group_id'] = $data['scope'] === 'cell' ? $data['cell_group_id'] : null;
        $data['is_recurring'] = $data['classification'] === 'recurring';
        $data['qr_enabled'] = $request->boolean('qr_enabled');

        if (!$data['is_recurring']) {
            $data['recurrence_frequency'] = null;
            $data['recurrence_days'] = null;
        }

        unset($data['banner']);

        return [$data, $sessions->all(), $prices, $churchIds];
    }

    /**
     * Saves the form's sessions: updates the ones that already exist,
     * adds new ones, removes the ones taken off the form (past check-ins
     * keep their record; their session link is cleared).
     */
    private function syncSessions(Program $program, array $sessions): void
    {
        $keep = [];
        foreach ($sessions as $session) {
            $attributes = collect($session)->only(['name', 'start_time', 'end_time', 'sort_order'])->all();
            $existing = $session['id'] ? $program->sessions()->whereKey($session['id'])->first() : null;

            if ($existing) {
                $existing->update($attributes);
                $keep[] = $existing->id;
            } else {
                $keep[] = $program->sessions()->create($attributes)->id;
            }
        }

        $program->sessions()->whereNotIn('id', $keep)->delete();
    }

    /** Saves a paid program's price per designation. */
    private function syncPrices(Program $program, array $prices): void
    {
        foreach ($prices as $designationId => $amount) {
            $program->designationPrices()->updateOrCreate(['designation_id' => $designationId], ['amount' => $amount]);
        }
    }

    public function setStatus(Request $request, Program $program, string $status)
    {
        $this->authorizeProgram('PROGRAMS_EDIT');

        abort_unless(in_array($status, ['draft', 'active', 'completed', 'cancelled']), 422, 'Invalid status.');

        $old = ['status' => $program->status];
        $program->update(['status' => $status]);

        ProgramAuditLog::record('program.status_changed', $program, $old, ['status' => $status]);

        return back()->with('success', 'Program status updated to ' . ucfirst($status) . '.');
    }

    /**
     * Can this user delete the program? Needs the "Delete programs" menu (the
     * route checks it). Global programs: super admin only. Others: every
     * church holding it must be one of the user's churches.
     */
    private function canDelete(Program $program): bool
    {
        $user = Auth::user();
        if (app(\App\Services\MenuAccess::class)->isAdmin($user)) {
            return true;
        }
        if ($program->scope === 'global') {
            return false;
        }

        $mine = app(\App\Services\ChurchScope::class)->ids($user);
        $churches = array_map('intval', $program->churchIds());
        if ($program->scope === 'department' && $program->department) {
            $churches[] = (int) $program->department->church_id;
        }
        if ($program->scope === 'cell' && $program->cellGroup) {
            $churches[] = (int) $program->cellGroup->church_id;
        }
        $churches = array_values(array_unique(array_filter($churches)));

        return $churches && !array_diff($churches, $mine);
    }

    /** What deleting the program would erase (shown in the warning). */
    private function deleteSummary(Program $program): array
    {
        $registrationIds = $program->registrations()->pluck('id');
        $payments = \App\Models\ProgramPayment::whereIn('registration_id', $registrationIds);

        $counts = [
            'registrations' => $registrationIds->count(),
            'attendance' => $program->attendances()->count(),
            'people_attended' => $program->attendances()->distinct('member_id')->count('member_id'),
            'days' => $program->occurrences()->count(),
            'payments' => (clone $payments)->count(),
            'paid_total' => (float) (clone $payments)->where('status', 'confirmed')->sum('amount'),
            'new_souls_first_visit' => \App\Models\Member::where('first_visit_program_id', $program->id)->count(),
            'sms_templates' => \App\Models\ProgramSmsTemplate::where('program_id', $program->id)->count(),
        ];
        $hasData = $counts['registrations'] + $counts['attendance'] + $counts['payments'] + $counts['new_souls_first_visit'] > 0;

        return [
            'id' => $program->id,
            'name' => $program->name,
            'status' => $program->status,
            'recurring' => $program->classification === 'recurring',
            'currency' => $program->currency,
            'counts' => $counts,
            'has_data' => $hasData,
            'can_delete' => $this->canDelete($program),
        ];
    }

    public function deleteInfo(Program $program)
    {
        return response()->json($this->deleteSummary($program));
    }

    /**
     * Deletes the program and everything recorded under it (registrations,
     * attendance, payments, days). People are kept: new souls only lose the
     * link to the program they first came to. If anything was recorded the
     * user must type the program's name to confirm.
     */
    public function destroy(Request $request, Program $program)
    {
        abort_unless($this->canDelete($program), 403, $program->scope === 'global'
            ? 'Only the super admin can delete a program held in all churches.'
            : 'This program is held in a church that is not one of yours.');

        $summary = $this->deleteSummary($program);
        if ($summary['has_data']) {
            $typed = trim(preg_replace('/\s+/', ' ', (string) $request->input('confirm_name')));
            $name = trim(preg_replace('/\s+/', ' ', $program->name));
            if (mb_strtolower($typed) !== mb_strtolower($name)) {
                throw ValidationException::withMessages([
                    'confirm_name' => 'Type the program name exactly to confirm. Nothing was deleted.',
                ]);
            }
        }

        $files = array_filter(array_merge(
            [$program->banner_path],
            \App\Models\ProgramPayment::whereIn('registration_id', $program->registrations()->pluck('id'))
                ->pluck('proof_path')->all()
        ));

        \Illuminate\Support\Facades\DB::transaction(function () use ($program, $summary) {
            ProgramAuditLog::record('program.deleted', $program, [
                'name' => $program->name,
                'scope' => $program->scope,
                'classification' => $program->classification,
                'churches' => $program->churchNames(),
                'start_date' => optional($program->start_date)->toDateString(),
            ] + $summary['counts'], null);
            $program->delete(); // the database removes registrations, attendance, payments...
        });

        foreach ($files as $f) {
            Storage::disk('public')->delete($f);
        }

        $msg = "Program \"{$summary['name']}\" was deleted.";
        if ($request->expectsJson()) {
            return response()->json(['message' => $msg]);
        }

        return redirect()->route('programs.index')->with('success', $msg);
    }

    public function show(Program $program)
    {
        $this->authorizeProgram('PROGRAMS_VIEW');

        $program->load(['sessions', 'designationPrices.designation']);
        $registrations = $program->registrations()->with(['member', 'payments', 'pricedDesignation'])->orderByDesc('created_at')->get();

        $attendanceStats = [
            'registered' => $registrations->count(),
            // People, not check-ins: with sessions a person checks in more than once.
            'attended' => $program->attendances()->whereIn('attendance_status', ['present', 'late'])->distinct('member_id')->count('member_id'),
            'absent' => $program->attendances()->where('attendance_status', 'absent')->count(),
            'new_souls' => $program->attendances()->whereHas('member', fn($q) => $q->where('member_type', 'new_soul'))->count(),
        ];
        $attendanceStats['rate'] = $attendanceStats['registered'] > 0
            ? round(($attendanceStats['attended'] / $attendanceStats['registered']) * 100, 2)
            : 0;

        $revenue = $registrations->sum(fn ($r) => $r->totalPaid());
        $outstanding = $registrations->where('registration_status', 'registered')->sum(fn ($r) => $r->balance());
        $paymentMethods = \App\Models\PledgePaymentMethod::where('is_active', true)->orderBy('name')->get();

        $occurrences = $program->occurrences()->orderByDesc('occurrence_date')->get();

        $recentActivity = ProgramAuditLog::where('subject_type', Program::class)
            ->where('subject_id', $program->id)
            ->with('actor')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();

        return view('portal.programs.show', compact(
            'program', 'registrations', 'attendanceStats', 'revenue', 'outstanding', 'paymentMethods', 'occurrences', 'recentActivity'
        ));
    }

    public function export(Request $request)
    {
        $this->authorizeProgram('PROGRAM_REPORTS_VIEW');

        $programs = $this->scopedProgramsQuery($request)->get();

        return Excel::download(new ProgramsExport($programs), 'programs-' . now()->format('Y-m-d_His') . '.xlsx');
    }
}

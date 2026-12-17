<?php

namespace App\Http\Controllers\API\Church;

use App\Http\Controllers\Controller;
use App\Models\MinistryYear;
use App\Models\ProgramAuditLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Administration > Ministry Years. One year is current: dashboards, souls
 * counts and cell reports show it by default. Closing it archives it (still
 * viewable by choosing it) and starts the next one, so counts start afresh.
 * Members, cells and departments are not touched.
 */
class MinistryYearController extends Controller
{
    public function index()
    {
        $years = MinistryYear::orderByDesc('starts_on')->get();
        $current = MinistryYear::current();
        $suggest = $this->nextAfter($current ?? $years->first());

        return view('portal.churches.ministry-years', compact('years', 'current', 'suggest'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $year = MinistryYear::create($data + ['status' => 'upcoming', 'created_by' => Auth::id()]);
        if (!MinistryYear::where('status', 'current')->exists() && Carbon::today()->betweenIncluded($year->starts_on, $year->ends_on)) {
            $year->update(['status' => 'current']);
        }
        ProgramAuditLog::record('ministry_year.created', $year, null, $data);

        return back()->with('success', 'Ministry year ' . $year->name . ' added' . ($year->status === 'current' ? ' and made current.' : '.'));
    }

    public function update(Request $request, MinistryYear $year)
    {
        abort_if($year->status === 'archived', 422, 'A closed year cannot be changed.');
        $old = $year->only(['name', 'starts_on', 'ends_on']);
        $data = $this->validated($request, $year->id);
        $year->update($data);
        ProgramAuditLog::record('ministry_year.updated', $year, $old, $data);

        return back()->with('success', 'Ministry year ' . $year->name . ' saved.');
    }

    /** Make a year the current one (the previous current one becomes archived). */
    public function makeCurrent(MinistryYear $year)
    {
        abort_if($year->status === 'current', 422, 'It is already the current year.');
        DB::transaction(function () use ($year) {
            MinistryYear::where('status', 'current')->get()->each(fn ($y) => $y->update(['status' => 'archived', 'closed_at' => now(), 'closed_by' => Auth::id()]));
            $year->update(['status' => 'current', 'closed_at' => null, 'closed_by' => null]);
        });
        ProgramAuditLog::record('ministry_year.made_current', $year, null, ['name' => $year->name]);

        return back()->with('success', $year->name . ' is now the current ministry year.');
    }

    /** Close the current year and start the next (created if it doesn't exist). */
    public function close(MinistryYear $year)
    {
        abort_unless($year->status === 'current', 422, 'Only the current year can be closed.');
        $next = DB::transaction(function () use ($year) {
            $year->update(['status' => 'archived', 'closed_at' => now(), 'closed_by' => Auth::id()]);
            $next = MinistryYear::where('status', 'upcoming')->where('starts_on', '>', $year->starts_on)->orderBy('starts_on')->first()
                ?? MinistryYear::create($this->nextAfter($year) + ['created_by' => Auth::id()]);
            $next->update(['status' => 'current']);

            return $next;
        });
        ProgramAuditLog::record('ministry_year.closed', $year, null, ['next' => $next->name]);

        return back()->with('success', $year->name . ' is closed (still viewable). ' . $next->name . ' is now the current ministry year: counts start afresh.');
    }

    public function destroy(MinistryYear $year)
    {
        abort_unless($year->status === 'upcoming', 422, 'Only an upcoming year can be deleted.');
        ProgramAuditLog::record('ministry_year.deleted', $year, $year->only(['name', 'starts_on', 'ends_on']), null);
        $year->delete();

        return back()->with('success', 'Deleted.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'starts_on' => 'required|date',
            'ends_on' => 'required|date|after:starts_on',
        ]);
        $overlap = MinistryYear::when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->first();
        if ($overlap) {
            throw \Illuminate\Validation\ValidationException::withMessages(['starts_on' => 'These dates overlap ministry year ' . $overlap->name . ' (' . $overlap->dates() . ').']);
        }

        return $data;
    }

    /** Same length as the given year, starting the day after it ends. */
    private function nextAfter(?MinistryYear $year): array
    {
        if (!$year) {
            $start = Carbon::today()->month >= 9 ? Carbon::create(Carbon::today()->year, 9, 1) : Carbon::create(Carbon::today()->year - 1, 9, 1);
        } else {
            $start = $year->ends_on->copy()->addDay();
        }
        $end = $year ? $start->copy()->addDays($year->starts_on->diffInDays($year->ends_on)) : $start->copy()->addYear()->subDay();
        if ($year && $end->day !== $year->ends_on->day && $start->copy()->addYear()->subDay()->diffInDays($end) <= 2) {
            $end = $start->copy()->addYear()->subDay(); // keep e.g. Aug 31 across leap years
        }

        return [
            'name' => $start->year === $end->year ? (string) $start->year : $start->year . '/' . $end->year,
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
        ];
    }
}

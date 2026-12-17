<?php

namespace App\Http\Controllers\API\Church;

use App\Exports\DepartmentsExport;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\Department;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class DepartmentManagementController extends Controller
{
    /**
     * Build the base, hierarchy-scoped + filtered departments query shared
     * by the index listing and the Excel export.
     */
    private function scopedDepartmentsQuery(Request $request)
    {
        $member = Auth::user()->member;

        if (!$member && Auth::user()->role !== 'ADMIN') {
            abort(403, 'No member record found.');
        }

        $userChurch = $member ? Church::find($member->church_id) : null;

        if (!$userChurch && Auth::user()->role !== 'ADMIN') {
            abort(403, 'Church not found.');
        }

        $query = Department::with([
            'church',
            'members.church',
            'members.member_roles.member_designation',
        ])->withCount('members');

        // Own church; a pastor / head: their churches and all under them (App\Services\ChurchScope).
        if (Auth::user()->role !== 'ADMIN') {
            $query->whereIn('church_id', app(\App\Services\ChurchScope::class)->ids());
        }

        if ($request->filled('q')) {
            $query->where('name', 'like', '%' . $request->q . '%');
        }

        if ($request->filled('church_id')) {
            $query->where('church_id', $request->church_id);
        }

        return $query->orderBy('name');
    }

    public function index(Request $request)
    {
        $departments = $this->scopedDepartmentsQuery($request)
            ->paginate(10)
            ->withQueryString();

        $member = Auth::user()->member;

        $churches = Church::whereIn('id', app(\App\Services\ChurchScope::class)->ids())->orderBy('name')->get();

        $allDepartments = $this->scopedDepartmentsQuery($request)->get();

        $stats = [
            'total'       => $allDepartments->count(),
            'members'     => $allDepartments->sum(fn ($g) => $g->members->where('member_type', '!=', 'new_soul')->count()),
            'with_head'   => $allDepartments->filter(fn($d) => $d->members->contains(fn($m) => $m->pivot->role === 'DEPARTMENT_HEAD'))->count(),
        ];
        $stats['without_head'] = $stats['total'] - $stats['with_head'];

        // Other groups of each church, for "Move to" in the Manage popup.
        $siblingsByChurch = Department::whereIn('church_id', app(\App\Services\ChurchScope::class)->ids())
            ->orderBy('name')->get(['id', 'name', 'church_id'])->groupBy('church_id');

        return view('portal.departments.index', compact('departments', 'churches', 'stats', 'siblingsByChurch'));
    }

    public function export(Request $request)
    {
        $departments = $this->scopedDepartmentsQuery($request)->get();

        $filename = 'departments-' . now()->format('Y-m-d_His') . '.xlsx';

        return Excel::download(new DepartmentsExport($departments), $filename);
    }

    public function update(Request $request, Department $department)
    {
        app(\App\Services\ChurchScope::class)->authorize((int) $department->church_id);
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $department->update([
            'name' => $request->name,
            'description' => $request->description,
        ]);

        return back()->with('success', 'Department updated successfully.');
    }

    /*
     | People in the department: add, change role, move, remove (App\Services\GroupMembers).
     */

    /** Select2 look-up of people of the department's church who can be added. */
    public function candidates(Request $request, Department $department, \App\Services\GroupMembers $members)
    {
        return response()->json(['results' => $members->candidates('department', $department, (string) $request->q)->map(fn ($m) => [
            'id' => $m->id,
            'text' => trim($m->first_name . ' ' . $m->last_name) . ($m->phone ? ' (' . $m->phone . ')' : '') . ($m->member_type === 'new_soul' ? ' - new soul' : '')
                . ((int) $m->church_id !== (int) $department->church_id ? ' - ' . optional($m->church)->name : ''),
        ])]);
    }

    public function addMember(Request $request, Department $department, \App\Services\GroupMembers $members)
    {
        $data = $request->validate(['member_id' => 'required|integer|exists:members,id', 'role' => 'nullable|string|max:50']);

        return back()->with('success', $members->add('department', $department, (int) $data['member_id'], $data['role'] ?? null, Auth::id()))->with('open_department', $department->id);
    }

    public function setRole(Request $request, Department $department, Member $member, \App\Services\GroupMembers $members)
    {
        $data = $request->validate(['role' => 'required|string|max:50']);

        return back()->with('success', $members->setRole('department', $department, $member, $data['role']))->with('open_department', $department->id);
    }

    public function moveMember(Request $request, Department $department, Member $member, \App\Services\GroupMembers $members)
    {
        $data = $request->validate(['to_id' => 'required|integer|exists:departments,id']);
        $to = Department::findOrFail($data['to_id']);

        return back()->with('success', $members->move('department', $department, $member, $to))->with('open_department', $department->id);
    }

    public function removeMember(Department $department, Member $member, \App\Services\GroupMembers $members)
    {
        return back()->with('success', $members->remove('department', $department, $member))->with('open_department', $department->id);
    }
}

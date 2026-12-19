<?php

namespace App\Http\Controllers\API\Church;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Models\BibleClass;
use App\Models\Member;
use App\Models\ProgramAuditLog;
use App\Services\BibleClasses;
use App\Services\GroupMembers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Administration > Bible Classes (classes per church, teachers, students)
 * and My Bible Class (teachers mark Foundation School progress).
 */
class BibleClassController extends Controller
{
    use ScopesChurches;

    public function __construct(private BibleClasses $classes)
    {
    }

    public function index(Request $request)
    {
        $churches = $this->visibleChurches();
        $classes = BibleClass::with(['church:id,name', 'members' => fn ($q) => $q->with('foundationClasses')])
            ->whereIn('church_id', $churches->pluck('id'))
            ->when($request->filled('church'), fn ($q) => $q->where('church_id', (int) $request->church))
            ->when($request->get('status', 'active') !== 'all', fn ($q) => $q->where('status', $request->get('status', 'active')))
            ->orderBy('name')->get();
        $siblingsByChurch = $classes->groupBy('church_id');

        $settings = BibleClasses::settings();

        return view('portal.bible-classes.index', compact('classes', 'churches', 'siblingsByChurch', 'settings'));
    }

    /** Super admin: the class names churches choose from and the 7 lesson titles. */
    public function settings(Request $request)
    {
        abort_unless(Auth::user()->role === 'ADMIN', 403, 'Only the super admin can change Bible Class settings.');
        $data = $request->validate([
            'class_names' => 'required|string|max:5000',
            'lessons' => 'required|array|size:' . \App\Models\MemberFoundationClass::TOTAL,
            'lessons.*' => 'required|string|max:120',
        ]);
        $names = collect(preg_split('/\r\n|\r|\n/', $data['class_names']))->map(fn ($n) => trim($n))->filter()
            ->map(fn ($n) => mb_substr($n, 0, 255))->unique(fn ($n) => mb_strtolower($n))->values()->all();
        if (!$names) {
            return back()->withErrors(['class_names' => 'Add at least one class name.']);
        }
        $lessons = [];
        foreach (array_values($data['lessons']) as $i => $title) {
            $lessons[$i + 1] = trim($title);
        }
        \App\Models\AppSetting::put(BibleClasses::SETTINGS_KEY, ['class_names' => $names, 'lessons' => $lessons], Auth::id());

        return back()->with('success', 'Bible Class settings saved.');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'church_id' => 'required|integer|exists:churches,id',
            'name' => ['required', 'string', Rule::in(BibleClasses::classNames())],
            'description' => 'nullable|string|max:255',
        ], ['name.in' => 'Choose a class name from the list. The super admin can add names in Settings.']);
        abort_unless($this->visibleChurches()->contains('id', (int) $data['church_id']), 403, 'Choose one of your churches.');
        $class = BibleClass::create($data + ['created_by' => Auth::id(), 'status' => 'active']);
        ProgramAuditLog::record('bible_class.created', $class, null, $data);

        return back()->with('success', 'Class ' . $class->name . ' created. Open it to add the teacher and students.')->with('open_bible_class', $class->id);
    }

    public function update(Request $request, BibleClass $class)
    {
        $this->assertMine($class);
        $data = $request->validate([
            'name' => ['required', 'string', Rule::in(array_merge(BibleClasses::classNames(), [$class->name]))],
            'description' => 'nullable|string|max:255',
            'status' => 'nullable|in:active,finished',
        ], ['name.in' => 'Choose a class name from the list.']);
        $class->update(array_filter($data, fn ($v) => $v !== null) + ['description' => $data['description'] ?? null]);

        return back()->with('success', 'Class saved.')->with('open_bible_class', $class->id);
    }

    public function status(Request $request, BibleClass $class)
    {
        $this->assertMine($class);
        $data = $request->validate(['status' => 'required|in:active,finished']);
        $class->update($data);

        return back()->with('success', $class->name . ($data['status'] === 'finished' ? ' marked finished.' : ' is active again.'));
    }

    /* People in the class (App\Services\GroupMembers, like cells and departments). */

    public function candidates(Request $request, BibleClass $class, GroupMembers $members)
    {
        return response()->json(['results' => $members->candidates('bible_class', $class, (string) $request->q)->map(fn ($m) => [
            'id' => $m->id,
            'text' => trim($m->first_name . ' ' . $m->last_name) . ($m->phone ? ' (' . $m->phone . ')' : '') . ($m->member_type === 'new_soul' ? ' - new soul' : '')
                . ((int) $m->church_id !== (int) $class->church_id ? ' - ' . optional($m->church)->name : ''),
        ])]);
    }

    public function addMember(Request $request, BibleClass $class, GroupMembers $members)
    {
        $data = $request->validate(['member_id' => 'required|integer|exists:members,id', 'role' => 'nullable|string|max:50']);

        return back()->with('success', $members->add('bible_class', $class, (int) $data['member_id'], $data['role'] ?? null, Auth::id()))->with('open_bible_class', $class->id);
    }

    public function setRole(Request $request, BibleClass $class, Member $member, GroupMembers $members)
    {
        $data = $request->validate(['role' => 'required|string|max:50']);

        return back()->with('success', $members->setRole('bible_class', $class, $member, $data['role']))->with('open_bible_class', $class->id);
    }

    public function moveMember(Request $request, BibleClass $class, Member $member, GroupMembers $members)
    {
        $data = $request->validate(['to_id' => 'required|integer|exists:bible_classes,id']);

        return back()->with('success', $members->move('bible_class', $class, $member, BibleClass::findOrFail($data['to_id'])))->with('open_bible_class', $class->id);
    }

    public function removeMember(BibleClass $class, Member $member, GroupMembers $members)
    {
        return back()->with('success', $members->remove('bible_class', $class, $member))->with('open_bible_class', $class->id);
    }

    /** My Bible Class: the classes I teach and their students' progress. */
    public function mine(Request $request)
    {
        $user = Auth::user();
        $classes = $this->classes->taughtBy($user);
        if ($request->filled('class') && !$classes->contains('id', (int) $request->class)) {
            $extra = BibleClass::with('church:id,name')->find((int) $request->class);
            if ($extra && $this->classes->canManage($user, $extra)) {
                $classes->push($extra);
            }
        }
        $current = $classes->firstWhere('id', (int) $request->class) ?? $classes->first();

        return view('portal.bible-classes.mine', [
            'classes' => $classes,
            'current' => $current,
            'students' => $current ? $this->classes->students($current) : collect(),
            'teachers' => $current ? $current->teachers()->get() : collect(),
        ]);
    }

    public function progress(Request $request, BibleClass $class, Member $member)
    {
        abort_unless($this->classes->canTeach(Auth::user(), $class), 403, 'You do not teach this class.');
        $data = $request->validate([
            'classes' => 'nullable|array',
            'classes.*.done' => 'nullable|in:1',
            'classes.*.date' => 'nullable|date|before_or_equal:today',
        ]);
        $done = collect($data['classes'] ?? [])->filter(fn ($c) => !empty($c['done']))->map(fn ($c) => $c['date'] ?? null)->all();
        $msg = $this->classes->markProgress($class, $member, $done, Auth::id());

        return back()->with('success', trim($member->first_name . ' ' . $member->last_name) . ': ' . count($done) . ' of ' . \App\Models\MemberFoundationClass::TOTAL . ' classes done. ' . ($msg ?? ''));
    }

    private function assertMine(BibleClass $class): void
    {
        abort_unless($this->visibleChurches()->contains('id', $class->church_id), 403, 'This class is not in one of your churches.');
    }
}

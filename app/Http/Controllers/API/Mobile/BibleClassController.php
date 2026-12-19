<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\BibleClass;
use App\Models\Member;
use App\Models\MemberFoundationClass;
use App\Services\BibleClasses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** App: My Bible Class - teachers mark Foundation School progress. */
class BibleClassController extends Controller
{
    public function __construct(private BibleClasses $classes)
    {
    }

    public function mine()
    {
        $classes = $this->classes->taughtBy(Auth::user());

        return response()->json([
            'total_classes' => MemberFoundationClass::TOTAL,
            'lessons' => collect(BibleClasses::lessonTitles())->map(fn ($t, $no) => ['no' => $no, 'title' => $t])->values(),
            'classes' => $classes->map(fn (BibleClass $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'church' => optional($c->church)->name,
                'status' => $c->status,
                'students' => $this->classes->students($c)->map(fn ($s) => BibleClasses::studentPayload($s))->values(),
            ])->values(),
        ]);
    }

    /** POST {classes: {"1": "2026-12-01", "2": null, ...}} = the classes done (others cleared). */
    public function progress(Request $request, BibleClass $class, Member $member)
    {
        abort_unless($this->classes->canTeach(Auth::user(), $class), 403, 'You do not teach this class.');
        $data = $request->validate(['classes' => 'present|array', 'classes.*' => 'nullable|date|before_or_equal:today']);
        $msg = $this->classes->markProgress($class, $member, $data['classes'], Auth::id());
        $member = $member->fresh()->load('foundationClasses', 'church:id,name');

        return response()->json(['message' => trim('Saved. ' . ($msg ?? '')), 'student' => BibleClasses::studentPayload($member)]);
    }
}

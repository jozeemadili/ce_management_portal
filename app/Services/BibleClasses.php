<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\BibleClass;
use App\Models\Member;
use App\Models\MemberFoundationClass;
use App\Models\ProgramAuditLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bible Class Teachers: they see the students of their classes and mark
 * Foundation School progress (classes 1..7). Finishing all classes makes a
 * new soul a member (same rule as Follow-up).
 */
class BibleClasses
{
    public const SETTINGS_KEY = 'bible_classes';

    /** Set by the super admin in Bible Classes > Settings, so every church uses the same names. */
    public const DEFAULTS = [
        'class_names' => ['Foundation School'],
        'lessons' => [
            1 => 'The New Creature',
            2 => 'The Holy Spirit',
            3 => 'Christian Doctrines',
            4 => 'Evangelism',
            5 => 'Introduction to Cell Ministry',
            6 => 'Christian Character and Prosperity',
            7 => 'The Local Church and Loveworld Inc.',
        ],
    ];

    public function __construct(private InviteeManager $invitees)
    {
    }

    public static function settings(): array
    {
        $s = AppSetting::get(self::SETTINGS_KEY, self::DEFAULTS);
        $s['class_names'] = array_values(array_filter(array_map('trim', (array) ($s['class_names'] ?? [])))) ?: self::DEFAULTS['class_names'];
        $lessons = [];
        for ($no = 1; $no <= MemberFoundationClass::TOTAL; $no++) {
            $lessons[$no] = trim((string) ($s['lessons'][$no] ?? $s['lessons'][(string) $no] ?? '')) ?: (self::DEFAULTS['lessons'][$no] ?? 'Class ' . $no);
        }
        $s['lessons'] = $lessons;

        return $s;
    }

    /** Names a new class can be given. */
    public static function classNames(): array
    {
        return self::settings()['class_names'];
    }

    /** [class_no => title] for the 7 Foundation School lessons. */
    public static function lessonTitles(): array
    {
        return self::settings()['lessons'];
    }

    /** Classes the user teaches (or assists). */
    public function taughtBy(User $user): Collection
    {
        $member = $user->member;
        if (!$member) {
            return collect();
        }

        return BibleClass::with('church:id,name')
            ->whereHas('members', fn ($q) => $q->where('members.id', $member->id)->whereIn('bible_class_members.role', BibleClass::TEACHER_ROLES))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderBy('name')->get();
    }

    public function teaches(User $user, BibleClass $class): bool
    {
        return $this->taughtBy($user)->contains('id', $class->id);
    }

    /** Pastors / Bible Classes users of the class's church; ADMIN. */
    public function canManage(User $user, BibleClass $class): bool
    {
        return $user->role === 'ADMIN'
            || (app(MenuAccess::class)->can($user, 'church_setup.bible_classes') && app(ChurchScope::class)->sees((int) $class->church_id, $user));
    }

    public function canTeach(User $user, BibleClass $class): bool
    {
        return $this->teaches($user, $class) || $this->canManage($user, $class);
    }

    /** Students with their completed classes. */
    public function students(BibleClass $class): Collection
    {
        return $class->students()->with(['foundationClasses', 'church:id,name'])->orderBy('first_name')->get();
    }

    /**
     * Saves a student's progress: $classes = [class_no => date|null] of the
     * classes done (others are cleared). Returns a message if they became a member.
     */
    public function markProgress(BibleClass $class, Member $student, array $classes, int $userId): ?string
    {
        abort_unless($class->students()->where('members.id', $student->id)->exists(), 404, 'This person is not a student of this class.');
        $old = $student->foundationClasses()->pluck('class_no')->all();
        $done = collect($classes)->filter(fn ($d, $no) => (int) $no >= 1 && (int) $no <= MemberFoundationClass::TOTAL)
            ->mapWithKeys(fn ($d, $no) => [(int) $no => $d ?: null])->all();

        if ($student->member_type === 'new_soul') {
            // Same rules as Follow-up (status, becoming a member).
            $msg = $this->invitees->recordProgress($student, $done, null, $student->follow_up_status ?: 'new', $userId);
        } else {
            $msg = DB::transaction(function () use ($student, $done, $userId) {
                $dated = collect($done)->map(fn ($d) => $d ?: now()->toDateString());
                MemberFoundationClass::where('member_id', $student->id)->whereNotIn('class_no', $dated->keys()->all() ?: [0])->delete();
                foreach ($dated as $no => $date) {
                    MemberFoundationClass::updateOrCreate(['member_id' => $student->id, 'class_no' => $no], ['completed_on' => $date, 'recorded_by' => $userId]);
                }
                $finished = $dated->count() >= MemberFoundationClass::TOTAL;
                $student->update(['foundation_clases' => $finished ? 'yes' : null, 'foundation_clases_date' => $finished ? $dated->max() : null]);

                return null;
            });
        }
        ProgramAuditLog::record('bible_class.progress', $student, ['classes' => $old], ['classes' => array_keys($done), 'bible_class_id' => $class->id]);

        return $msg;
    }

    /** For the app / JSON. */
    public static function studentPayload(Member $m): array
    {
        $done = $m->foundationClasses->keyBy('class_no');
        $titles = self::lessonTitles();

        return [
            'id' => $m->id,
            'name' => trim($m->first_name . ' ' . $m->last_name),
            'phone' => $m->phone,
            'is_new_soul' => $m->member_type === 'new_soul',
            'church' => optional($m->church)->name,
            'done' => $done->count(),
            'total' => MemberFoundationClass::TOTAL,
            'finished' => $m->foundation_clases === 'yes' || $done->count() >= MemberFoundationClass::TOTAL,
            'classes' => collect(range(1, MemberFoundationClass::TOTAL))->map(fn ($no) => [
                'no' => $no,
                'title' => $titles[$no] ?? null,
                'done' => $done->has($no),
                'date' => optional(optional($done->get($no))->completed_on)->toDateString(),
            ])->values(),
        ];
    }
}

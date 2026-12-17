<?php

namespace App\Services;

use App\Models\CellGroup;
use App\Models\Department;
use App\Models\Member;
use App\Models\ProgramAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * People in a cell or a department: add, change role, move, remove.
 *
 *  - Members and new souls can both be in a group.
 *  - A person is in one cell at a time, but may be in several departments.
 *  - A group has one leader and one assistant: giving that role to someone
 *    makes the previous holder a member again.
 *  - People of the group's church or the churches under it (that the user
 *    may see), and only groups of the user's churches (ChurchScope).
 *  - Adding someone who is already in another cell moves them here.
 */
class GroupMembers
{
    public const KINDS = [
        'cell' => [
            'model' => CellGroup::class,
            'table' => 'cell_group_members',
            'key' => 'cell_group_id',
            'relation' => 'cell_groups',
            'roles' => ['CELL_LEADER' => 'Cell Leader', 'ASSISTANT_CELL_LEADER' => 'Assistant Leader', 'CELL_MEMBER' => 'Member'],
            'single' => ['CELL_LEADER', 'ASSISTANT_CELL_LEADER'],
            'member_role' => 'CELL_MEMBER',
            'one_per_person' => true,
            'noun' => 'cell',
        ],
        'department' => [
            'model' => Department::class,
            'table' => 'department_members',
            'key' => 'department_id',
            'relation' => 'departments',
            'roles' => ['DEPARTMENT_HEAD' => 'Department Head', 'ASSISTANT_HEAD' => 'Assistant Head', 'member' => 'Member'],
            'single' => ['DEPARTMENT_HEAD', 'ASSISTANT_HEAD'],
            'member_role' => 'member',
            'one_per_person' => false,
            'noun' => 'department',
        ],
        'bible_class' => [
            'model' => \App\Models\BibleClass::class,
            'table' => 'bible_class_members',
            'key' => 'bible_class_id',
            'relation' => 'bible_classes',
            'roles' => ['TEACHER' => 'Teacher', 'ASSISTANT_TEACHER' => 'Assistant Teacher', 'STUDENT' => 'Student'],
            'single' => [],
            'member_role' => 'STUDENT',
            'one_per_person' => false,
            'noun' => 'class',
        ],
    ];

    public function __construct(private ChurchScope $scope)
    {
    }

    public static function config(string $kind): array
    {
        return self::KINDS[$kind];
    }

    /** Role label, treating any unknown / legacy value (e.g. "member") as Member. */
    public static function roleLabel(string $kind, ?string $role): string
    {
        return self::KINDS[$kind]['roles'][$role] ?? 'Member';
    }

    /** People of the group's church who can be added (for a cell: not in any cell yet). */
    public function candidates(string $kind, Model $group, string $q = ''): Collection
    {
        $c = self::config($kind);
        $this->scope->authorize((int) $group->church_id);
        $like = '%' . mb_strtolower(trim($q)) . '%';

        return Member::with($c['one_per_person'] ? [$c['relation'] . ':id,name', 'church:id,name'] : ['church:id,name'])
            ->whereIn('church_id', $this->memberChurchIds($group))
            ->where('is_training', false)
            ->whereIn('member_type', ['member', 'new_soul'])
            ->whereDoesntHave($c['relation'], fn ($d) => $d->where($c['table'] . '.' . $c['key'], $group->id))
            ->when(trim($q) !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw('LOWER(first_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                ->orWhereRaw("LOWER(CONCAT(first_name, ' ', COALESCE(last_name, ''))) LIKE ?", [$like])
                // Only search phones when digits were typed ('' would match everyone).
                ->when(preg_replace('/\D/', '', $q) !== '', fn ($p) => $p->orWhere('phone', 'like', '%' . ltrim(preg_replace('/\D/', '', $q), '0') . '%'))))
            ->orderBy('first_name')
            ->limit(50)
            ->get(['id', 'first_name', 'last_name', 'phone', 'member_type', 'church_id']);
    }

    /**
     * Churches whose people may join a group: its own church and the churches
     * under it, limited to the churches the user may see.
     *
     * @return array<int, int>
     */
    public function memberChurchIds(Model $group): array
    {
        $ids = ChurchScope::withDescendants([(int) $group->church_id]);
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user && $user->role !== 'ADMIN') {
            $ids = array_values(array_intersect($ids, $this->scope->ids($user)));
        }

        return $ids ?: [(int) $group->church_id];
    }

    public function add(string $kind, Model $group, int $memberId, ?string $role, ?int $userId): string
    {
        $c = self::config($kind);
        $this->scope->authorize((int) $group->church_id);
        $member = Member::findOrFail($memberId);
        $role = $this->validRole($kind, $role);

        if (!in_array((int) $member->church_id, $this->memberChurchIds($group), true)) {
            throw ValidationException::withMessages(['member' => $this->name($member) . " is not in this {$c['noun']}'s church or the churches under it."]);
        }
        if ($this->inGroup($kind, $group, $member)) {
            throw ValidationException::withMessages(['member' => $this->name($member) . " is already in this {$c['noun']}."]);
        }
        $other = $c['one_per_person'] ? $member->{$c['relation']}()->first() : null;
        if ($other) {
            $this->scope->authorize((int) $other->church_id, $this->name($member) . ' is in a cell of a church that is not yours.');
        }

        return DB::transaction(function () use ($kind, $c, $group, $member, $role, $userId, $other) {
            $note = '';
            if ($other) {
                // One cell per person: leaving the old cell.
                DB::table($c['table'])->where($c['key'], $other->id)->where('member_id', $member->id)->delete();
                $this->audit("{$kind}.member_moved", $other, ['member_id' => $member->id, $c['key'] => $other->id], [$c['key'] => $group->id]);
                $note = ' (Moved from ' . strtoupper($other->name) . '.)';
            }
            $note .= $this->freeRole($kind, $group, $role, $member->id);
            DB::table($c['table'])->insert([$c['key'] => $group->id, 'member_id' => $member->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit("{$kind}.member_added", $group, null, ['member_id' => $member->id, 'role' => $role]);

            return $this->name($member) . ' added as ' . self::roleLabel($kind, $role) . '.' . $note;
        });
    }

    public function setRole(string $kind, Model $group, Member $member, ?string $role): string
    {
        $c = self::config($kind);
        $this->scope->authorize((int) $group->church_id);
        $role = $this->validRole($kind, $role);
        $current = $this->pivotRole($kind, $group, $member);
        abort_if($current === false, 404, "This person is not in this {$c['noun']}.");

        return DB::transaction(function () use ($kind, $c, $group, $member, $role, $current) {
            $note = $this->freeRole($kind, $group, $role, $member->id);
            DB::table($c['table'])->where($c['key'], $group->id)->where('member_id', $member->id)->update(['role' => $role, 'updated_at' => now()]);
            $this->audit("{$kind}.role_changed", $group, ['member_id' => $member->id, 'role' => $current], ['member_id' => $member->id, 'role' => $role]);

            return $this->name($member) . ' is now ' . self::roleLabel($kind, $role) . '.' . $note;
        });
    }

    /** Moves a person to another group of the same church. Keeps their role if it is free there. */
    public function move(string $kind, Model $group, Member $member, Model $to): string
    {
        $c = self::config($kind);
        $this->scope->authorize((int) $group->church_id);
        $this->scope->authorize((int) $to->church_id);
        $current = $this->pivotRole($kind, $group, $member);
        abort_if($current === false, 404, "This person is not in this {$c['noun']}.");

        if ((int) $to->id === (int) $group->id) {
            throw ValidationException::withMessages(['member' => "Choose another {$c['noun']}."]);
        }
        if ((int) $to->church_id !== (int) $group->church_id) {
            throw ValidationException::withMessages(['member' => "Choose a {$c['noun']} of the same church."]);
        }
        if ($this->inGroup($kind, $to, $member)) {
            throw ValidationException::withMessages(['member' => $this->name($member) . ' is already in ' . strtoupper($to->name) . '.']);
        }

        return DB::transaction(function () use ($kind, $c, $group, $member, $to, $current) {
            $role = in_array($current, $c['single'], true) && $this->holder($kind, $to, $current) ? $c['member_role'] : ($current ?: $c['member_role']);
            DB::table($c['table'])->where($c['key'], $group->id)->where('member_id', $member->id)->delete();
            DB::table($c['table'])->insert([$c['key'] => $to->id, 'member_id' => $member->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit("{$kind}.member_moved", $group, ['member_id' => $member->id, $c['key'] => $group->id, 'role' => $current], [$c['key'] => $to->id, 'role' => $role]);

            return $this->name($member) . ' moved to ' . strtoupper($to->name) . ' as ' . self::roleLabel($kind, $role) . '.'
                . ($role !== $current && $current ? ' (That ' . $c['noun'] . ' already has a ' . self::roleLabel($kind, $current) . ').' : '');
        });
    }

    public function remove(string $kind, Model $group, Member $member): string
    {
        $c = self::config($kind);
        $this->scope->authorize((int) $group->church_id);
        $current = $this->pivotRole($kind, $group, $member);
        abort_if($current === false, 404, "This person is not in this {$c['noun']}.");

        DB::table($c['table'])->where($c['key'], $group->id)->where('member_id', $member->id)->delete();
        $this->audit("{$kind}.member_removed", $group, ['member_id' => $member->id, 'role' => $current], null);

        return $this->name($member) . " was removed from the {$c['noun']}.";
    }

    private function validRole(string $kind, ?string $role): string
    {
        $c = self::config($kind);
        if (!$role) {
            return $c['member_role'];
        }
        if (!array_key_exists($role, $c['roles'])) {
            throw ValidationException::withMessages(['role' => 'Choose a valid role.']);
        }

        return $role;
    }

    /** One leader / one assistant: the previous holder becomes a member. Returns a note for the message. */
    private function freeRole(string $kind, Model $group, string $role, int $exceptMemberId): string
    {
        $c = self::config($kind);
        if (!in_array($role, $c['single'], true)) {
            return '';
        }
        $holder = $this->holder($kind, $group, $role, $exceptMemberId);
        if (!$holder) {
            return '';
        }
        DB::table($c['table'])->where($c['key'], $group->id)->where('member_id', $holder->id)->update(['role' => $c['member_role'], 'updated_at' => now()]);

        return ' ' . $this->name($holder) . ' is now a Member.';
    }

    private function holder(string $kind, Model $group, string $role, ?int $exceptMemberId = null): ?Member
    {
        $c = self::config($kind);
        $id = DB::table($c['table'])->where($c['key'], $group->id)->where('role', $role)
            ->when($exceptMemberId, fn ($q) => $q->where('member_id', '!=', $exceptMemberId))->value('member_id');

        return $id ? Member::find($id) : null;
    }

    /** @return string|null|false the role, or false when not in the group */
    private function pivotRole(string $kind, Model $group, Member $member)
    {
        $c = self::config($kind);
        $row = DB::table($c['table'])->where($c['key'], $group->id)->where('member_id', $member->id)->first();

        return $row ? $row->role : false;
    }

    private function inGroup(string $kind, Model $group, Member $member): bool
    {
        return $this->pivotRole($kind, $group, $member) !== false;
    }

    private function name(Member $m): string
    {
        return trim($m->first_name . ' ' . $m->last_name);
    }

    private function audit(string $action, Model $group, ?array $old, ?array $new): void
    {
        ProgramAuditLog::record($action, $group, $old, $new);
    }
}

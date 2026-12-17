<?php

namespace App\Services;

use App\Models\CellGroup;
use App\Models\Church;
use App\Models\Department;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who a General SMS goes to.
 *
 *  - target: churches (one or more; a zone or group can include every church
 *    under it), cells (one or more) or departments (one or more);
 *  - people: everyone / members only / new souls only;
 *  - random: optionally only N people picked at random.
 *
 * Only churches the sender may see; training records never included; one
 * message per phone number.
 */
class SmsAudience
{
    public const TARGETS = [
        'churches' => 'Churches',
        'cells' => 'Cells',
        'departments' => 'Departments',
    ];

    public const PEOPLE = [
        'all' => 'Everyone (members and new souls)',
        'members' => 'Members only',
        'new_souls' => 'New souls only',
    ];

    /** Placeholders the sender can put in the message. */
    public const PLACEHOLDERS = [
        '{first_name}' => 'First name',
        '{full_name}' => 'First and last name',
    ];

    /**
     * @param  array  $f  normalised filters (see normalise())
     * @param  array<int>|null  $scope  church ids the sender may reach (null = all)
     */
    public function query(array $f, ?array $scope): Builder
    {
        $query = Member::query()
            ->where('is_training', false)
            ->whereNotNull('phone')->where('phone', '!=', '');

        switch ($f['target']) {
            case 'cells':
                $ids = $this->groupsInScope(CellGroup::class, $f['cell_ids'], $scope, 'cell_ids', 'Choose at least one cell.');
                $query->whereIn('id', fn ($q) => $q->select('member_id')->from('cell_group_members')->whereIn('cell_group_id', $ids));
                break;
            case 'departments':
                $ids = $this->groupsInScope(Department::class, $f['department_ids'], $scope, 'department_ids', 'Choose at least one department.');
                $query->whereIn('id', fn ($q) => $q->select('member_id')->from('department_members')->whereIn('department_id', $ids));
                break;
            default:
                $query->whereIn('church_id', $this->churchIds($f, $scope));
        }

        match ($f['people']) {
            'members' => $query->where('member_type', 'member'),
            'new_souls' => $query->where('member_type', 'new_soul'),
            default => $query->whereIn('member_type', ['member', 'new_soul']),
        };

        return $query;
    }

    /**
     * The people to text: [member_id, name, first_name, phone], one per phone,
     * random sample when asked; $only = exact member ids from a preview.
     */
    public function recipients(array $f, ?array $scope, ?array $only = null): Collection
    {
        $people = collect();
        $seen = [];
        $this->query($f, $scope)
            ->when($only !== null, fn ($q) => $q->whereIn('id', $only ?: [0]))
            ->select('id', 'first_name', 'last_name', 'phone')
            ->orderBy('first_name')->orderBy('id')
            ->chunk(1000, function ($members) use (&$people, &$seen) {
                foreach ($members as $m) {
                    $phone = SmsService::normalisePhone($m->phone);
                    if ($phone === null || isset($seen[$phone])) {
                        continue;
                    }
                    $seen[$phone] = true;
                    $people->push([
                        'member_id' => $m->id,
                        'first_name' => trim((string) $m->first_name),
                        'name' => trim($m->first_name . ' ' . $m->last_name),
                        'phone' => $phone,
                    ]);
                }
            });

        if ($only === null && $f['random'] && $f['random'] < $people->count()) {
            $people = $people->shuffle()->take($f['random'])->sortBy('name')->values();
        }

        return $people->values();
    }

    /** The message as one person gets it. */
    public static function render(string $message, array $person): string
    {
        return trim(strtr($message, [
            '{first_name}' => self::nice($person['first_name'] ?? ''),
            '{full_name}' => self::nice($person['name'] ?? ''),
        ]));
    }

    /** SMS parts a message uses (GSM: 160 for one, 153 each when longer). */
    public static function parts(string $message): int
    {
        $len = mb_strlen($message);

        return $len === 0 ? 0 : ($len <= 160 ? 1 : (int) ceil($len / 153));
    }

    /** Filters from the form, cleaned. */
    public static function normalise(array $in): array
    {
        $ints = fn ($v) => array_values(array_unique(array_filter(array_map('intval', (array) ($v ?? [])))));

        return [
            'target' => array_key_exists($in['target'] ?? '', self::TARGETS) ? $in['target'] : 'churches',
            'church_ids' => $ints($in['church_ids'] ?? []),
            'include_sub' => filter_var($in['include_sub'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'cell_ids' => $ints($in['cell_ids'] ?? []),
            'department_ids' => $ints($in['department_ids'] ?? []),
            'people' => array_key_exists($in['people'] ?? '', self::PEOPLE) ? $in['people'] : 'all',
            'random' => max(0, (int) ($in['random'] ?? 0)) ?: null,
        ];
    }

    /** Human description, e.g. "Members only - Cells: A, B (random 20)". */
    public function label(array $f, ?array $scope): string
    {
        $names = fn ($model, $ids) => $model::whereIn('id', $ids)->orderBy('name')->pluck('name')->map(fn ($n) => strtoupper($n));
        $list = fn ($c) => $c->count() > 3 ? $c->take(3)->implode(', ') . ' +' . ($c->count() - 3) . ' more' : $c->implode(', ');

        $where = match ($f['target']) {
            'cells' => 'Cells: ' . $list($names(CellGroup::class, $f['cell_ids'])),
            'departments' => 'Departments: ' . $list($names(Department::class, $f['department_ids'])),
            default => $f['church_ids']
                ? $list($names(Church::class, $f['church_ids'])) . ($f['include_sub'] ? ' (and churches under)' : '')
                : 'All my churches',
        };

        return self::PEOPLE[$f['people']] . ' - ' . $where . ($f['random'] ? " (random {$f['random']})" : '');
    }

    /** @return array<int> */
    private function churchIds(array $f, ?array $scope): array
    {
        if (!$f['church_ids']) {
            return $scope ?? Church::pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        foreach ($f['church_ids'] as $id) {
            if ($scope !== null && !in_array($id, $scope, true)) {
                throw ValidationException::withMessages(['church_ids' => 'One of the churches is not yours.']);
            }
        }
        $ids = $f['include_sub'] ? ChurchScope::withDescendants($f['church_ids']) : $f['church_ids'];

        return $scope === null ? $ids : array_values(array_intersect($ids, $scope));
    }

    /** @return array<int> */
    private function groupsInScope(string $model, array $ids, ?array $scope, string $field, string $message): array
    {
        if (!$ids) {
            throw ValidationException::withMessages([$field => $message]);
        }
        $groups = $model::whereIn('id', $ids)->get(['id', 'church_id']);
        if ($groups->count() !== count($ids) || ($scope !== null && $groups->contains(fn ($g) => !in_array((int) $g->church_id, $scope, true)))) {
            throw ValidationException::withMessages([$field => 'One of the chosen groups is not in your churches.']);
        }

        return $groups->pluck('id')->all();
    }

    /** "JOHN" / "john" -> "John". */
    private static function nice(string $name): string
    {
        return mb_convert_case(mb_strtolower(trim($name)), MB_CASE_TITLE);
    }
}

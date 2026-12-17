<?php

namespace App\Services;

use App\Models\CellGroup;
use App\Models\Department;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Who a General SMS goes to: members of the sender's churches (one church or
 * all of them), optionally only members / only new souls / one cell / one
 * department. Training records are never included.
 */
class SmsAudience
{
    public const GROUPS = [
        'all' => 'Everyone (members and new souls)',
        'members' => 'Members only',
        'new_souls' => 'New souls only',
        'cell' => 'A cell',
        'department' => 'A department',
    ];

    /**
     * @param  array{church?: int|null, group?: string, cell_id?: int|null, department_id?: int|null}  $filters
     * @param  array<int>|null  $scope  church ids the sender may reach (null = every church)
     */
    public function query(array $filters, ?array $scope): Builder
    {
        $church = $filters['church'] ?? null;
        if ($church && $scope !== null && !in_array((int) $church, $scope, true)) {
            throw ValidationException::withMessages(['church' => 'This church is not one of yours.']);
        }
        $group = $filters['group'] ?? 'all';

        $query = Member::query()
            ->where('is_training', false)
            ->whereNotNull('phone')->where('phone', '!=', '')
            ->when($church, fn ($q) => $q->where('church_id', $church))
            ->when(!$church && $scope !== null, fn ($q) => $q->whereIn('church_id', $scope));

        switch ($group) {
            case 'members':
                $query->where('member_type', 'member');
                break;
            case 'new_souls':
                $query->where('member_type', 'new_soul');
                break;
            case 'cell':
                $cell = $this->groupInScope(CellGroup::class, $filters['cell_id'] ?? null, $scope, 'cell_id', 'Choose a cell.');
                $query->whereIn('id', fn ($q) => $q->select('member_id')->from('cell_group_members')->where('cell_group_id', $cell->id));
                break;
            case 'department':
                $dept = $this->groupInScope(Department::class, $filters['department_id'] ?? null, $scope, 'department_id', 'Choose a department.');
                $query->whereIn('id', fn ($q) => $q->select('member_id')->from('department_members')->where('department_id', $dept->id));
                break;
            default:
                $query->whereIn('member_type', ['member', 'new_soul']);
        }

        return $query;
    }

    /** Distinct valid phone numbers (255XXXXXXXXX). */
    public function phones(array $filters, ?array $scope): array
    {
        $phones = [];
        $this->query($filters, $scope)->select('id', 'phone')->chunkById(1000, function ($members) use (&$phones) {
            foreach ($members as $m) {
                if ($p = SmsService::normalisePhone($m->phone)) {
                    $phones[$p] = $p;
                }
            }
        });

        return array_values($phones);
    }

    /** Human description, e.g. "Members only - CHRIST EMBASSY MBEZI". */
    public function label(array $filters, ?string $churchName): string
    {
        $group = $filters['group'] ?? 'all';
        $what = match ($group) {
            'cell' => 'Cell: ' . optional(CellGroup::find($filters['cell_id'] ?? 0))->name,
            'department' => 'Department: ' . optional(Department::find($filters['department_id'] ?? 0))->name,
            default => self::GROUPS[$group] ?? self::GROUPS['all'],
        };

        return $what . ' - ' . ($churchName ? strtoupper($churchName) : 'all my churches');
    }

    /** SMS parts a message uses (GSM: 160 for one, 153 each when longer). */
    public static function parts(string $message): int
    {
        $len = mb_strlen($message);

        return $len <= 160 ? 1 : (int) ceil($len / 153);
    }

    private function groupInScope(string $model, $id, ?array $scope, string $field, string $message)
    {
        $group = $id ? $model::find($id) : null;
        if (!$group || ($scope !== null && !in_array((int) $group->church_id, $scope, true))) {
            throw ValidationException::withMessages([$field => $message]);
        }

        return $group;
    }
}

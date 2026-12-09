<?php

namespace App\Services;

use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Souls Won / Saved / Pending - one definition for the portal and the app:
 *
 *  - Won:     every new soul recorded (walk-in, brought by a member,
 *             registered at an event), counted on the day first seen.
 *  - Saved:   of those, the ones who became full members (finished the
 *             foundation classes or were made a member).
 *  - Pending: of those, still being followed up (not a member, not closed).
 *  - Closed:  followed up but stopped (status Closed).
 *
 * A period filters on the day they were won, so "Saved" for a period means
 * "won in that period and saved since" - the same group of people.
 * Training (practice) records are left out.
 */
class SoulStats
{
    public const FIRST_SEEN = 'COALESCE(first_visit_date, CAST(created_at AS DATE))';

    /**
     * @param  array<int, int>|Collection|null  $churchIds  null = every church
     */
    public function base($churchIds = null, ?string $from = null, ?string $to = null): Builder
    {
        return Member::query()
            ->where('is_training', false)
            ->where(fn ($q) => $q->whereNotNull('first_visit_date')->orWhere('member_type', 'new_soul'))
            ->when(!is_null($churchIds), fn ($q) => $q->whereIn('church_id', collect($churchIds)->all()))
            ->when($from, fn ($q) => $q->whereRaw(self::FIRST_SEEN . ' >= ?', [$from]))
            ->when($to, fn ($q) => $q->whereRaw(self::FIRST_SEEN . ' <= ?', [$to]));
    }

    /** @return array{won:int, saved:int, pending:int, closed:int, saved_rate:int} */
    public function summary($churchIds = null, ?string $from = null, ?string $to = null): array
    {
        $row = $this->base($churchIds, $from, $to)->selectRaw(
            "COUNT(*) AS won,
             SUM(CASE WHEN member_type = 'member' THEN 1 ELSE 0 END) AS saved,
             SUM(CASE WHEN member_type = 'new_soul' AND COALESCE(follow_up_status, 'new') <> 'closed' THEN 1 ELSE 0 END) AS pending,
             SUM(CASE WHEN member_type = 'new_soul' AND follow_up_status = 'closed' THEN 1 ELSE 0 END) AS closed"
        )->first();

        $won = (int) $row->won;
        $saved = (int) $row->saved;

        return [
            'won' => $won,
            'saved' => $saved,
            'pending' => (int) $row->pending,
            'closed' => (int) $row->closed,
            'saved_rate' => $won ? (int) round($saved * 100 / $won) : 0,
        ];
    }

    /** Won / Saved per church (highest won first). */
    public function byChurch($churchIds = null, ?string $from = null, ?string $to = null): Collection
    {
        return $this->base($churchIds, $from, $to)
            ->selectRaw("church_id, COUNT(*) AS won,
                SUM(CASE WHEN member_type = 'member' THEN 1 ELSE 0 END) AS saved,
                SUM(CASE WHEN member_type = 'new_soul' AND COALESCE(follow_up_status, 'new') <> 'closed' THEN 1 ELSE 0 END) AS pending")
            ->groupBy('church_id')
            ->with('church:id,name')
            ->orderByDesc('won')
            ->get();
    }

    /** Members who brought the most souls in the period (soul winners). */
    public function topWinners($churchIds = null, ?string $from = null, ?string $to = null, int $limit = 10): Collection
    {
        return $this->base($churchIds, $from, $to)
            ->whereNotNull('invited_by_member_id')
            ->selectRaw("invited_by_member_id, COUNT(*) AS won,
                SUM(CASE WHEN member_type = 'member' THEN 1 ELSE 0 END) AS saved")
            ->groupBy('invited_by_member_id')
            ->with('invitedByMember:id,first_name,last_name,church_id', 'invitedByMember.church:id,name')
            ->orderByDesc('won')
            ->limit($limit)
            ->get();
    }

    /**
     * Won and saved per month for the last $months months (oldest first).
     *
     * @return array<int, array{label:string, won:int, saved:int}>
     */
    public function trend($churchIds = null, int $months = 6): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonthsNoOverflow($i);
            $s = $this->summary($churchIds, $start->toDateString(), $start->copy()->endOfMonth()->toDateString());
            $out[] = ['label' => $start->format('M Y'), 'won' => $s['won'], 'saved' => $s['saved']];
        }

        return $out;
    }

    /**
     * A named period -> [from, to, label]. Unknown / "all" = no limit.
     *
     * @return array{0: ?string, 1: ?string, 2: string}
     */
    public static function period(?string $period, ?string $from = null, ?string $to = null): array
    {
        $today = Carbon::today();

        return match ($period) {
            'today' => [$today->toDateString(), $today->toDateString(), 'Today'],
            'week' => [$today->copy()->startOfWeek()->toDateString(), $today->toDateString(), 'This week'],
            'month' => [$today->copy()->startOfMonth()->toDateString(), $today->toDateString(), 'This month'],
            'year' => [$today->copy()->startOfYear()->toDateString(), $today->toDateString(), 'This year'],
            'custom' => [$from ?: null, $to ?: null, trim(($from ? Carbon::parse($from)->format('d M Y') : '…') . ' - ' . ($to ? Carbon::parse($to)->format('d M Y') : 'today'))],
            default => [null, null, 'All time'],
        };
    }
}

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
    // The day a soul was won: the evangelism date, else the first visit, else when recorded.
    public const FIRST_SEEN = 'COALESCE(won_on, first_visit_date, CAST(created_at AS DATE))';

    /**
     * @param  array<int, int>|Collection|null  $churchIds  null = every church
     */
    public function base($churchIds = null, ?string $from = null, ?string $to = null, ?int $winnerId = null): Builder
    {
        return Member::query()
            // A person's own souls: the ones they brought / invited.
            ->when($winnerId, fn ($q) => $q->where('invited_by_member_id', $winnerId))
            ->where('is_training', false)
            ->whereNull('removed_at') // removed from follow-up: not counted
            ->where(fn ($q) => $q->whereNotNull('first_visit_date')->orWhereNotNull('won_on')->orWhere('member_type', 'new_soul'))
            ->when(!is_null($churchIds), fn ($q) => $q->whereIn('church_id', collect($churchIds)->all()))
            ->when($from, fn ($q) => $q->whereRaw(self::FIRST_SEEN . ' >= ?', [$from]))
            ->when($to, fn ($q) => $q->whereRaw(self::FIRST_SEEN . ' <= ?', [$to]));
    }

    /** @return array{won:int, saved:int, pending:int, closed:int, saved_rate:int} */
    public function summary($churchIds = null, ?string $from = null, ?string $to = null, ?int $winnerId = null): array
    {
        $row = $this->base($churchIds, $from, $to, $winnerId)->selectRaw(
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
    public function trend($churchIds = null, int $months = 6, ?int $winnerId = null): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonthsNoOverflow($i);
            $s = $this->summary($churchIds, $start->toDateString(), $start->copy()->endOfMonth()->toDateString(), $winnerId);
            $out[] = ['label' => $start->format('M Y'), 'won' => $s['won'], 'saved' => $s['saved']];
        }

        return $out;
    }

    /**
     * Where a member stands among the soul winners of their church for the
     * period: [rank (1 = most souls), number of winners]. Rank is null when
     * they have no souls in the period.
     *
     * @return array{rank: ?int, of: int}
     */
    public function rank(Member $member, ?string $from = null, ?string $to = null): array
    {
        // Winners are compared within the winner's own church (souls may be
        // assigned to other churches).
        $counts = $this->base(null, $from, $to)
            ->whereIn('invited_by_member_id', Member::where('church_id', $member->church_id)->select('id'))
            ->selectRaw('invited_by_member_id, COUNT(*) AS won')
            ->groupBy('invited_by_member_id')
            ->pluck('won', 'invited_by_member_id');
        $mine = (int) ($counts[$member->id] ?? 0);

        return [
            'rank' => $mine ? $counts->filter(fn ($won) => (int) $won > $mine)->count() + 1 : null,
            'of' => $counts->count(),
        ];
    }

    /** A member's own souls (newest first) with their follow-up progress. */
    public function soulsOf(Member $member, ?string $from = null, ?string $to = null, int $limit = 200): Collection
    {
        return $this->base(null, $from, $to, $member->id)
            ->with(['church:id,name', 'cell_groups:id,name'])
            ->withCount('foundationClasses')
            ->orderByRaw(self::FIRST_SEEN . ' DESC')->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Souls with a GPS point (where they were won), for the Souls Map.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function mapPoints($churchIds = null, ?string $from = null, ?string $to = null, ?int $winnerId = null): Collection
    {
        return $this->base($churchIds, $from, $to, $winnerId)
            ->whereNotNull('won_lat')->whereNotNull('won_lng')
            ->with(['church:id,name', 'invitedByMember:id,first_name,last_name'])
            ->limit(5000)
            ->get(['id', 'first_name', 'last_name', 'phone', 'won_photo', 'church_id', 'member_type', 'location', 'won_on', 'first_visit_date', 'created_at',
                'won_lat', 'won_lng', 'won_accuracy', 'invited_by', 'invited_by_member_id'])
            ->map(fn ($m) => [
                'lat' => (float) $m->won_lat,
                'lng' => (float) $m->won_lng,
                'id' => $m->id,
                'name' => trim($m->first_name . ' ' . $m->last_name),
                'phone' => $m->phone,
                'photo' => $m->won_photo ? route('souls.photo', $m->id) : null,
                'area' => $m->location,
                'won_on' => optional($m->won_on ?? $m->first_visit_date ?? $m->created_at)->toDateString(),
                'won_by' => Evangelism::wonBy($m),
                'church' => optional($m->church)->name,
                'saved' => $m->member_type === 'member',
                'came' => (bool) $m->first_visit_date,
            ]);
    }

    /**
     * The most impacted places: points grouped by the area name people typed
     * (or, without a name, into ~1 km squares).
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $points
     */
    public static function hotspots(Collection $points, int $limit = 10): Collection
    {
        return $points
            // Same typed area name = same place; points without a name group into ~1 km squares.
            ->groupBy(fn ($p) => trim((string) $p['area']) !== ''
                ? 'area:' . mb_strtolower(preg_replace('/\s+/', ' ', trim($p['area'])))
                : 'grid:' . round($p['lat'], 2) . ',' . round($p['lng'], 2))
            ->map(function ($group) {
                $area = $group->pluck('area')->filter()->map(fn ($a) => ucwords(mb_strtolower(trim($a))))->countBy()->sortDesc()->keys()->first();

                return [
                    'lat' => round($group->avg('lat'), 5),
                    'lng' => round($group->avg('lng'), 5),
                    'area' => $area ?: 'Unnamed place',
                    'won' => $group->count(),
                    'saved' => $group->where('saved', true)->count(),
                    'winners' => $group->pluck('won_by')->filter()->unique()->count(),
                ];
            })
            ->sortByDesc('won')
            ->take($limit)
            ->values();
    }

    /**
     * One soul for a list (portal page and app): who, when won, where, and
     * how far they are (status, foundation classes, cell, member).
     */
    public static function row(Member $m): array
    {
        $status = $m->member_type === 'member' ? 'became_member' : ($m->follow_up_status ?: 'new');
        $labels = \App\Http\Controllers\API\Church\InviteeController::STATUSES + ['became_member' => 'Member (saved)'];

        return [
            'id' => $m->id,
            'name' => trim($m->first_name . ' ' . $m->last_name),
            'phone' => $m->phone,
            'won_on' => optional($m->won_on ?? $m->first_visit_date ?? $m->created_at)->toDateString(),
            'source' => $m->won_source ?: ($m->first_visit_date ? 'visit' : 'event'),
            // Evangelism souls: have they come to church yet?
            'came_to_church' => (bool) $m->first_visit_date,
            'first_visit' => optional($m->first_visit_date)->toDateString(),
            'church' => optional($m->church)->name,
            'status' => $status,
            'status_label' => $labels[$status] ?? ucfirst(str_replace('_', ' ', $status)),
            'saved' => $m->member_type === 'member',
            'foundation_done' => min((int) ($m->foundation_classes_count ?? 0), \App\Models\MemberFoundationClass::TOTAL),
            'foundation_total' => \App\Models\MemberFoundationClass::TOTAL,
            'cell' => optional($m->cell_groups->first())->name,
        ];
    }

    /**
     * A named period -> [from, to, label]. Unknown / "all" = no limit.
     *
     * @return array{0: ?string, 1: ?string, 2: string}
     */
    /**
     * Period choices for dashboards: the current ministry year first, then
     * past (archived) ministry years, then the usual ones.
     */
    public static function periodOptions(bool $custom = true): array
    {
        $current = \App\Models\MinistryYear::current();
        $options = ['ministry' => $current ? 'This ministry year (' . $current->name . ')' : 'This year'];
        foreach (\App\Models\MinistryYear::list() as $y) {
            if (!$current || $y->id !== $current->id) {
                $options['my' . $y->id] = $y->label() . ($y->status === 'archived' ? ' (closed)' : ($y->status === 'upcoming' ? ' (upcoming)' : ''));
            }
        }

        return $options + ['all' => 'All time', 'today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'year' => 'This calendar year']
            + ($custom ? ['custom' => 'Choose dates...'] : []);
    }

    /** Default period of dashboards: the current ministry year. */
    public const DEFAULT_PERIOD = 'ministry';

    public static function period(?string $period, ?string $from = null, ?string $to = null): array
    {
        $today = Carbon::today();

        // Ministry years: 'ministry' = current, 'my{id}' = a chosen one.
        if ($period === 'ministry' || (is_string($period) && preg_match('/^my(\d+)$/', $period))) {
            $year = $period === 'ministry'
                ? \App\Models\MinistryYear::current()
                : \App\Models\MinistryYear::list()->firstWhere('id', (int) substr($period, 2));
            if ($year) {
                return [$year->starts_on->toDateString(), $year->ends_on->toDateString(), $year->label()];
            }
            $period = 'year';
        }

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

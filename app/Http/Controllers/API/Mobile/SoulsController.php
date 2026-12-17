<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Services\SoulStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Mobile app: souls won / saved / pending.
 *  - mine():      the signed-in person's own souls (everyone).
 *  - dashboard(): the church-wide view for pastors / heads, over the
 *                 churches they lead (same numbers as the portal's
 *                 New Souls Dashboard).
 * Query: period = all|today|week|month|year|custom (+ from, to).
 */
class SoulsController extends Controller
{
    use ScopesChurches;

    public function mine(Request $request, SoulStats $stats)
    {
        $member = Auth::user()->member;
        abort_unless($member, 404, 'Your account is not linked to a church member.');

        [$from, $to, $label] = SoulStats::period($request->get('period', SoulStats::DEFAULT_PERIOD), $request->get('from'), $request->get('to'));
        [$yearFrom, $yearTo] = SoulStats::period('year');

        return response()->json([
            'period' => $label,
            'periods' => SoulStats::periodOptions(),
            'summary' => $stats->summary(null, $from, $to, $member->id),
            'all_time' => $stats->summary(null, null, null, $member->id),
            'rank' => $stats->rank($member, $yearFrom, $yearTo) + ['church' => optional($member->church)->name],
            'trend' => $stats->trend(null, 6, $member->id),
            'souls' => $stats->soulsOf($member, $from, $to)->map(fn ($m) => SoulStats::row($m))->values(),
        ]);
    }

    /**
     * Record souls I won through evangelism.
     * Body: won_on (date), people: [{first_name, last_name, phone, location, gender}]
     */
    public function record(Request $request, \App\Services\Evangelism $evangelism)
    {
        $member = Auth::user()->member;
        abort_unless($member, 404, 'Your account is not linked to a church member.');

        $data = $request->validate([
            'won_on' => 'nullable|date|before_or_equal:today',
            'people' => 'required|array|min:1|max:30',
            'people.*.first_name' => 'nullable|string|max:100',
            'people.*.last_name' => 'nullable|string|max:100',
            'people.*.phone' => 'nullable|string|max:30',
            'people.*.location' => 'nullable|string|max:255',
            'people.*.gender' => 'nullable|in:male,female',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'photo' => 'nullable|image|max:8192',
        ]);

        $result = $evangelism->record($member, $data['people'], $data['won_on'] ?? now()->toDateString(), Auth::id(), $request->only(['lat', 'lng', 'accuracy']), $request->file('photo'));
        $n = count($result['recorded']);

        return response()->json([
            'message' => $n ? "{$n} soul" . ($n === 1 ? '' : 's') . ' recorded. Glory to God!' : 'Nobody new was recorded.',
            'recorded' => $result['recorded'],
            'skipped' => $result['skipped'],
        ], $n ? 201 : 422);
    }

    public function dashboard(Request $request, SoulStats $stats)
    {
        $churches = $this->visibleChurches();
        $churchIds = $churches->pluck('id');
        if ($request->filled('church') && $churchIds->contains((int) $request->church)) {
            $churchIds = collect([(int) $request->church]);
        }

        [$from, $to, $label] = SoulStats::period($request->get('period', SoulStats::DEFAULT_PERIOD), $request->get('from'), $request->get('to'));

        return response()->json([
            'period' => $label,
            'periods' => SoulStats::periodOptions(),
            'churches' => $churches->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'summary' => $stats->summary($churchIds, $from, $to),
            'trend' => $stats->trend($churchIds, 6),
            'by_church' => $stats->byChurch($churchIds, $from, $to)->map(fn ($r) => [
                'church' => optional($r->church)->name,
                'won' => (int) $r->won,
                'saved' => (int) $r->saved,
                'pending' => (int) $r->pending,
            ])->values(),
            'top_winners' => $stats->topWinners($churchIds, $from, $to)->map(fn ($r) => [
                'name' => trim(optional($r->invitedByMember)->first_name . ' ' . optional($r->invitedByMember)->last_name),
                'church' => optional(optional($r->invitedByMember)->church)->name,
                'won' => (int) $r->won,
                'saved' => (int) $r->saved,
            ])->values(),
        ]);
    }
}

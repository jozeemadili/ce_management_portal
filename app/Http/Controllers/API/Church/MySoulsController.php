<?php

namespace App\Http\Controllers\API\Church;

use App\Http\Controllers\Controller;
use App\Services\SoulStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Summary > My Souls: the souls the signed-in person won (brought to a
 * service, invited, or registered for an event) and how far each one is.
 * The church-wide view for pastors is the New Souls Dashboard.
 */
class MySoulsController extends Controller
{
    public function index(Request $request, SoulStats $stats)
    {
        $member = Auth::user()->member;
        $period = $request->get('period', 'all');
        [$from, $to, $periodLabel] = SoulStats::period($period, $request->get('from'), $request->get('to'));

        if (!$member) {
            return view('portal.souls.mine', ['member' => null, 'period' => $period, 'periodLabel' => $periodLabel, 'from' => $from, 'to' => $to]);
        }

        [$yearFrom, $yearTo] = SoulStats::period('year');

        return view('portal.souls.mine', [
            'member' => $member,
            'period' => $period,
            'periodLabel' => $periodLabel,
            'from' => $from,
            'to' => $to,
            'summary' => $stats->summary(null, $from, $to, $member->id),
            'allTime' => $stats->summary(null, null, null, $member->id),
            'rank' => $stats->rank($member, $yearFrom, $yearTo),
            'trend' => $stats->trend(null, 6, $member->id),
            'souls' => $stats->soulsOf($member, $from, $to)->map(fn ($m) => SoulStats::row($m)),
        ]);
    }
}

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
        $period = $request->get('period', SoulStats::DEFAULT_PERIOD);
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
            'mapPoints' => $stats->mapPoints(null, $from, $to, $member->id)->values(),
        ]);
    }

    /** Record Souls Won: people I reached through evangelism (names, phone, area). */
    public function store(Request $request, \App\Services\Evangelism $evangelism)
    {
        $member = Auth::user()->member;
        abort_unless($member, 403, 'Your account is not linked to a church member.');

        $data = $request->validate([
            'won_on' => 'required|date|before_or_equal:today',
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

        $result = $evangelism->record($member, $data['people'], $data['won_on'], Auth::id(), $request->only(['lat', 'lng', 'accuracy']), $request->file('photo'));

        $message = count($result['recorded'])
            ? count($result['recorded']) . ' soul' . (count($result['recorded']) === 1 ? '' : 's') . ' recorded: ' . implode(', ', $result['recorded']) . '. Glory to God!'
            : 'Nobody new was recorded.';

        return redirect()->route('my-souls.index')
            ->with('success', $message)
            ->with('skipped', $result['skipped']);
    }
}

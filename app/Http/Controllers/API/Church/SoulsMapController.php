<?php

namespace App\Http\Controllers\API\Church;

use App\Http\Controllers\Concerns\ScopesChurches;
use App\Http\Controllers\Controller;
use App\Services\SoulStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Souls Map: where souls were won (GPS captured when recording
 * evangelism), on a map of Tanzania - heat layer, clusters and the most
 * impacted places - for the churches the user leads (ChurchScope).
 */
class SoulsMapController extends Controller
{
    use ScopesChurches;

    public function index(Request $request, SoulStats $stats)
    {
        $churches = $this->visibleChurches();
        $churchIds = Auth::user()->role === 'ADMIN' && !$request->filled('church') ? null : $churches->pluck('id');
        $selected = $request->filled('church') ? $churches->firstWhere('id', (int) $request->church) : null;
        if ($selected) {
            $churchIds = collect([$selected->id]);
        }

        $period = $request->get('period', 'all');
        [$from, $to, $periodLabel] = SoulStats::period($period, $request->get('from'), $request->get('to'));

        $points = $stats->mapPoints($churchIds, $from, $to);
        $total = $stats->summary($churchIds, $from, $to)['won'];

        return view('portal.souls.map', [
            'churches' => $churches,
            'selected' => $selected,
            'period' => $period,
            'periodLabel' => $periodLabel,
            'from' => $from,
            'to' => $to,
            'points' => $points->values(),
            'hotspots' => SoulStats::hotspots($points),
            'total' => $total,
        ]);
    }
}

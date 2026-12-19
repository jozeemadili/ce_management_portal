<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\PrayerSession;
use App\Services\PrayerTime;
use Illuminate\Http\Request;

/** Prayer Time in the app: timer, music, who prayed recently. Everyone. */
class PrayerTimeController extends Controller
{
    public function __construct(private PrayerTime $prayer)
    {
    }

    public function index(Request $request)
    {
        return response()->json($this->prayer->overview($request->user()));
    }

    public function start(Request $request)
    {
        $data = $request->validate(['minutes' => 'required|integer|min:1|max:240']);
        $session = $this->prayer->start($request->user(), (int) $data['minutes'], 'app');

        return response()->json(['session' => $this->prayer->payload($session)], 201);
    }

    public function finish(Request $request, PrayerSession $session)
    {
        abort_unless($session->user_id === $request->user()->id, 404);
        $session = $this->prayer->finish($session);

        return response()->json([
            'session' => $this->prayer->payload($session),
            'message' => $session->completed
                ? "Congratulations! You completed your {$session->minutes}-minute prayer session."
                : 'Session stopped after ' . max(1, intdiv($session->seconds_prayed, 60)) . ' minute(s).',
        ]);
    }
}

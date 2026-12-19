<?php

namespace App\Http\Controllers\API\Evangelism;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\PrayerSession;
use App\Services\PrayerTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Prayer Time (portal): start praying with a timer and music. Open to everyone. */
class PrayerTimeController extends Controller
{
    public function __construct(private PrayerTime $prayer)
    {
    }

    public function index()
    {
        return view('portal.evangelism.prayer-time', [
            'data' => $this->prayer->overview(Auth::user()),
            'settings' => $this->prayer->settings(),
            'isAdmin' => Auth::user()->role === 'ADMIN',
        ]);
    }

    public function overview()
    {
        return response()->json($this->prayer->overview(Auth::user()));
    }

    public function start(Request $request)
    {
        $data = $request->validate(['minutes' => 'required|integer|min:1|max:240']);
        $session = $this->prayer->start(Auth::user(), (int) $data['minutes'], 'portal');

        return response()->json(['session' => $this->prayer->payload($session)]);
    }

    public function finish(PrayerSession $session)
    {
        abort_unless($session->user_id === Auth::id(), 404);
        $session = $this->prayer->finish($session);

        return response()->json([
            'session' => $this->prayer->payload($session),
            'message' => $session->completed
                ? "Well done! You prayed for {$session->minutes} minutes."
                : 'Session stopped after ' . max(1, intdiv($session->seconds_prayed, 60)) . ' minute(s).',
        ]);
    }

    /** Super admin: default time, choices and music. */
    public function settings(Request $request)
    {
        abort_unless(Auth::user()->role === 'ADMIN', 403, 'Only the super admin can change Prayer Time settings.');
        $data = $request->validate([
            'default_minutes' => 'required|integer|min:1|max:240',
            'options' => 'nullable|string|max:100',
            'builtin_track' => 'nullable|boolean',
            'track' => 'nullable|file|mimetypes:audio/mpeg,audio/mp3,audio/mp4,audio/x-m4a,audio/aac,audio/ogg,audio/wav,audio/x-wav,video/mp4|max:25600',
            'track_title' => 'nullable|string|max:80',
            'remove_track' => 'nullable|string|max:40',
        ]);
        $s = $this->prayer->settings();
        $s['default_minutes'] = (int) $data['default_minutes'];
        $s['options'] = collect(preg_split('/[\s,]+/', (string) ($data['options'] ?? '')))->filter(fn ($m) => ctype_digit($m))
            ->map(fn ($m) => (int) $m)->filter(fn ($m) => $m >= 1 && $m <= 240)->unique()->sort()->values()->all() ?: PrayerTime::DEFAULTS['options'];
        $s['builtin_track'] = $request->boolean('builtin_track');
        $tracks = collect($s['tracks'] ?? []);

        if (!empty($data['remove_track'])) {
            $gone = $tracks->firstWhere('id', $data['remove_track']);
            if ($gone) {
                Storage::disk('public')->delete($gone['path']);
            }
            $tracks = $tracks->reject(fn ($t) => $t['id'] === $data['remove_track'])->values();
        }
        if ($request->hasFile('track')) {
            $file = $request->file('track');
            $tracks->push([
                'id' => Str::random(10),
                'title' => $data['track_title'] ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'path' => $file->store('prayer-music', 'public'),
            ]);
        }
        $s['tracks'] = $tracks->values()->all();
        AppSetting::put(PrayerTime::SETTINGS_KEY, $s, Auth::id());

        return back()->with('success', 'Prayer Time settings saved.');
    }
}

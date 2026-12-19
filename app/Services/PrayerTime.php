<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\PrayerSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Prayer Time: anyone can start a timed prayer session (default 30 minutes)
 * with soft instrumental music, and see who prayed recently. The countdown
 * runs from the server's start time, so leaving the screen does not stop it.
 */
class PrayerTime
{
    public const SETTINGS_KEY = 'prayer_time';

    public const DEFAULTS = [
        'default_minutes' => 30,
        'options' => [10, 15, 30, 45, 60],
        'tracks' => [],          // uploaded: [{id, title, path}]
        'builtin_track' => true, // the soft instrumental that ships with the portal
    ];

    /** Music that ships with the portal; the first one is the default in the app. */
    public const BUILTIN = [
        ['id' => 'builtin-focus', 'title' => 'Prayer focus', 'file' => 'audio/prayer-focus.m4a'],
        ['id' => 'builtin', 'title' => 'Soft worship pad', 'file' => 'audio/prayer-instrumental.m4a'],
    ];

    /** A session that is this many seconds short still counts as completed. */
    private const GRACE = 20;

    public function settings(): array
    {
        $s = AppSetting::get(self::SETTINGS_KEY, self::DEFAULTS);
        $s['options'] = collect($s['options'] ?: self::DEFAULTS['options'])->map(fn ($m) => (int) $m)
            ->push((int) $s['default_minutes'])->filter(fn ($m) => $m >= 1 && $m <= 240)->unique()->sort()->values()->all();

        return $s;
    }

    /** Music the person can choose from (URLs). */
    public function tracks(): array
    {
        $s = $this->settings();
        $list = [];
        foreach ($s['tracks'] ?? [] as $t) {
            if (!empty($t['path']) && Storage::disk('public')->exists($t['path'])) {
                $list[] = ['id' => (string) $t['id'], 'title' => $t['title'], 'url' => asset('storage/' . $t['path'])];
            }
        }
        $builtin = [];
        foreach (($s['builtin_track'] ?? true) ? self::BUILTIN : [] as $b) {
            if (is_file(public_path($b['file']))) {
                $builtin[] = ['id' => $b['id'], 'title' => $b['title'], 'url' => asset($b['file'])];
            }
        }

        // The church's own song comes first, so the app plays it by default.
        return array_merge($builtin, $list);
    }

    public function active(User $user): ?PrayerSession
    {
        return PrayerSession::where('user_id', $user->id)->whereNull('ended_at')->latest('started_at')->first();
    }

    public function start(User $user, int $minutes, string $source): PrayerSession
    {
        if ($open = $this->active($user)) {
            $this->finish($open);
        }
        $member = $user->member;
        $now = Carbon::now();

        return PrayerSession::create([
            'user_id' => $user->id,
            'member_id' => $member?->id,
            'church_id' => $member?->church_id,
            'minutes' => $minutes,
            'started_at' => $now,
            'ends_at' => $now->copy()->addMinutes($minutes),
            'source' => $source,
        ]);
    }

    /** Ends the session: completed when the whole time has passed. */
    public function finish(PrayerSession $session): PrayerSession
    {
        if ($session->ended_at) {
            return $session;
        }
        $now = Carbon::now();
        $end = $now->lt($session->ends_at) ? $now : $session->ends_at;
        $seconds = max(0, min($session->minutes * 60, $session->started_at->diffInSeconds($end)));
        $session->update([
            'ended_at' => $end,
            'seconds_prayed' => $seconds,
            'completed' => $seconds >= $session->minutes * 60 - self::GRACE,
        ]);

        return $session;
    }

    public function payload(PrayerSession $s): array
    {
        $remaining = $s->ended_at ? 0 : max(0, Carbon::now()->diffInSeconds($s->ends_at, false));

        return [
            'id' => $s->id,
            'minutes' => $s->minutes,
            'started_at' => $s->started_at->toIso8601String(),
            'ends_at' => $s->ends_at->toIso8601String(),
            'ended_at' => optional($s->ended_at)->toIso8601String(),
            'remaining_seconds' => (int) $remaining,
            'seconds_prayed' => $s->seconds_prayed,
            'completed' => $s->completed,
        ];
    }

    /** Everything the Prayer Time screen shows. */
    public function overview(User $user): array
    {
        $now = Carbon::now();
        $today = Carbon::today();
        $monthStart = $now->copy()->startOfMonth();

        $recent = PrayerSession::with(['member:id,first_name,last_name', 'user:id,first_name,last_name', 'church:id,name'])
            ->where('completed', true)->orderByDesc('ended_at')->limit(30)->get()
            ->map(function ($s) {
                $first = $s->member->first_name ?? $s->user->first_name ?? '';
                $last = $s->member->last_name ?? $s->user->last_name ?? '';

                return [
                    'name' => trim("$first $last") ?: 'Someone',
                    'initials' => mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1)) ?: '?',
                    'church' => $s->church->name ?? null,
                    'minutes' => $s->minutes,
                    'ended_at' => $s->ended_at->toIso8601String(),
                    'ago' => $s->ended_at->diffForHumans(),
                ];
            });

        $mine = PrayerSession::where('user_id', $user->id)->where('completed', true);
        $active = $this->active($user); // may be past its end: the screen then calls finish
        $s = $this->settings();

        return [
            'default_minutes' => (int) $s['default_minutes'],
            'options' => $s['options'],
            'tracks' => $this->tracks(),
            'active' => $active ? $this->payload($active) : null,
            'praying_now' => PrayerSession::whereNull('ended_at')->where('ends_at', '>', $now)->distinct('user_id')->count('user_id'),
            'prayed_today' => PrayerSession::where('completed', true)->where('ended_at', '>=', $today)->distinct('user_id')->count('user_id'),
            'my_sessions_month' => (clone $mine)->where('ended_at', '>=', $monthStart)->count(),
            'my_minutes_month' => (int) (clone $mine)->where('ended_at', '>=', $monthStart)->sum('minutes'),
            'my_sessions_total' => (clone $mine)->count(),
            'recent' => $recent,
        ];
    }
}

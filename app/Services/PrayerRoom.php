<?php

namespace App\Services;

use App\Models\Member;
use App\Models\PrayerLog;
use App\Models\PrayerRequest;
use App\Models\ProgramAuditLog;
use Illuminate\Support\Facades\DB;

/** Evangelism > Prayer Room: souls put up for intercession (portal and app). */
class PrayerRoom
{
    /** Puts a soul in the Prayer Room (or adds the need to their open request). */
    public function add(Member $member, string $need, int $userId): PrayerRequest
    {
        return DB::transaction(function () use ($member, $need, $userId) {
            $request = PrayerRequest::where('member_id', $member->id)->where('status', 'open')->first();
            if ($request) {
                $request->update(['need' => trim($request->need . "\n" . now()->format('d M') . ': ' . $need)]);
            } else {
                $request = PrayerRequest::create([
                    'member_id' => $member->id,
                    'church_id' => $member->church_id,
                    'need' => $need,
                    'status' => 'open',
                    'requested_by' => $userId,
                ]);
                ProgramAuditLog::record('prayer.added', $request, null, ['member_id' => $member->id]);
            }
            PrayerLog::create(['prayer_request_id' => $request->id, 'user_id' => $userId, 'kind' => 'added', 'note' => $need]);

            return $request;
        });
    }

    public function prayed(PrayerRequest $request, ?string $note, int $userId): void
    {
        PrayerLog::create(['prayer_request_id' => $request->id, 'user_id' => $userId, 'kind' => 'prayed', 'note' => $note ?: null]);
        $request->forceFill(['prayed_count' => $request->prayed_count + 1, 'last_prayed_at' => now()])->save();
    }

    /** answered / closed / open (reopen). */
    public function setStatus(PrayerRequest $request, string $status, ?string $note, int $userId): void
    {
        $request->update($status === 'open'
            ? ['status' => 'open', 'closed_by' => null, 'closed_at' => null]
            : ['status' => $status, 'outcome' => $note ?: $request->outcome, 'closed_by' => $userId, 'closed_at' => now()]);
        PrayerLog::create(['prayer_request_id' => $request->id, 'user_id' => $userId, 'kind' => $status === 'open' ? 'reopened' : $status, 'note' => $note ?: null]);
        ProgramAuditLog::record('prayer.' . ($status === 'open' ? 'reopened' : $status), $request, null, ['note' => $note]);
    }
}

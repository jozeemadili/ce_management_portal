<?php

namespace App\Services;

use App\Models\ProgramAuditLog;
use App\Models\SmsBroadcast;
use App\Models\SmsBroadcastRecipient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one SMS (optionally with each person's name) to a list of people and
 * keeps a row per recipient with the delivery status from Beem. Used by
 * General SMS and Birthday SMS.
 */
class SmsBroadcaster
{
    /**
     * @param  Collection  $people  [member_id, name, first_name, phone]
     */
    public function create(?int $userId, ?int $churchId, array $audience, string $message, Collection $people, bool $sendAfterResponse = true): SmsBroadcast
    {
        $broadcast = SmsBroadcast::create([
            'user_id' => $userId,
            'church_id' => $churchId,
            'audience' => $audience,
            'message' => $message,
            'recipients' => $people->count(),
            'status' => 'sending',
        ]);
        foreach ($people->chunk(500) as $chunk) {
            SmsBroadcastRecipient::insert($chunk->map(fn ($p) => [
                'sms_broadcast_id' => $broadcast->id,
                'member_id' => $p['member_id'],
                'name' => $p['name'],
                'phone' => $p['phone'],
                'message' => SmsAudience::render($message, $p),
                'status' => 'queued',
                'created_at' => now(),
                'updated_at' => now(),
            ])->values()->all());
        }
        ProgramAuditLog::record('sms.general_sent', $broadcast, null, ['recipients' => $people->count(), 'label' => $audience['label'] ?? '']);

        $id = $broadcast->id;
        if ($sendAfterResponse) {
            dispatch(fn () => app(self::class)->deliver($id))->afterResponse();
        } else {
            $this->deliver($id);
        }

        return $broadcast;
    }

    /** Sends the queued messages (people with the same text go together, 100 per request). */
    public function deliver(int $id): void
    {
        $broadcast = SmsBroadcast::find($id);
        if (!$broadcast) {
            return;
        }
        $sms = app(SmsService::class);
        $errors = [];
        try {
            $broadcast->people()->where('status', 'queued')->get()
                ->groupBy('message')
                ->each(function ($group, $message) use ($sms, &$errors) {
                    foreach ($group->chunk(100) as $chunk) {
                        $result = $sms->send($chunk->pluck('phone')->all(), $message);
                        $ok = $result['sent'] > 0;
                        if (!$ok) {
                            $errors[] = $result['message'];
                        }
                        SmsBroadcastRecipient::whereIn('id', $chunk->pluck('id'))->update([
                            'status' => $ok ? 'sent' : 'failed',
                            'request_id' => $result['request_ids'][0] ?? null,
                            'error' => $ok ? null : mb_substr($result['message'], 0, 250),
                            'updated_at' => now(),
                        ]);
                    }
                });
        } catch (Throwable $e) {
            Log::channel('sms')->error('Broadcast SMS failed', ['broadcast' => $id, 'error' => $e->getMessage()]);
            $broadcast->people()->where('status', 'queued')->update(['status' => 'failed', 'error' => 'Could not send.']);
            $errors[] = 'Could not send: ' . mb_substr($e->getMessage(), 0, 150);
        }
        $this->recount($broadcast, $errors ? implode('; ', array_unique($errors)) : null);
    }

    /**
     * Asks Beem for the delivery status of messages sent 5+ minutes ago that
     * are not final yet (local SMS has no push). Returns how many were checked.
     */
    public function checkDelivery(SmsBroadcast $broadcast, int $limit = 300): int
    {
        $sms = app(SmsService::class);
        $people = $broadcast->people()
            ->whereIn('status', ['sent', 'pending'])->whereNotNull('request_id')
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->orderByRaw('CASE WHEN checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('checked_at')
            ->limit($limit)->get();
        foreach ($people as $p) {
            $status = $sms->deliveryStatus($p->phone, $p->request_id);
            $p->forceFill(['status' => $status ? strtolower($status) : $p->status, 'checked_at' => now()])->save();
        }
        $this->recount($broadcast);

        return $people->count();
    }

    public function recount(SmsBroadcast $broadcast, ?string $result = null): void
    {
        $c = $broadcast->people()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $sent = (int) (($c['sent'] ?? 0) + ($c['pending'] ?? 0) + ($c['delivered'] ?? 0) + ($c['undelivered'] ?? 0));
        $queued = (int) ($c['queued'] ?? 0);
        $broadcast->update(array_filter([
            'sent' => $sent,
            'delivered' => (int) ($c['delivered'] ?? 0),
            'failed' => (int) (($c['failed'] ?? 0) + ($c['undelivered'] ?? 0)),
            'status' => $queued ? 'sending' : ($sent === 0 ? 'failed' : (($c['failed'] ?? 0) ? 'partial' : 'sent')),
            'result' => $result ? mb_substr($result, 0, 250) : null,
        ], fn ($v) => $v !== null));
    }
}

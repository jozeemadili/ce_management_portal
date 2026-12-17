<?php

namespace App\Services;

use App\Models\Member;
use App\Models\ProgramAuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Souls a member won through evangelism (outside a service): recorded as
 * new souls of the member's church, won by that member, so they count in
 * My Souls / Souls Dashboard. When they later check in on a Sunday (found
 * by phone), their first visit is recorded and "won by" shows at check-in.
 */
class Evangelism
{
    /**
     * @param  array<int, array{first_name?: string, last_name?: ?string, phone?: ?string, location?: ?string, gender?: ?string}>  $people
     * @param  array{lat: float, lng: float, accuracy?: ?int}|null  $where  GPS of the place the souls were won
     * @return array{recorded: array<int, string>, skipped: array<int, string>}
     */
    public function record(Member $winner, array $people, string $wonOn, ?int $userId, ?array $where = null, ?\Illuminate\Http\UploadedFile $photo = null): array
    {
        $where = self::validLocation($where);
        $people = array_values(array_filter($people, fn ($p) => trim((string) ($p['first_name'] ?? '')) !== ''));
        if (!$people) {
            throw ValidationException::withMessages(['people' => 'Enter at least one name.']);
        }

        $winnerName = trim($winner->first_name . ' ' . $winner->last_name);
        // One photo for the whole group, kept private (served via souls.photo).
        $photoPath = $photo ? $photo->store('soul-photos/' . now()->format('Y/m'), 'local') : null;
        $recorded = [];
        $skipped = [];

        DB::transaction(function () use ($winner, $people, $wonOn, $userId, $winnerName, $where, $photoPath, &$recorded, &$skipped) {
            foreach ($people as $p) {
                $name = trim(trim($p['first_name']) . ' ' . trim((string) ($p['last_name'] ?? '')));
                $phone = trim((string) ($p['phone'] ?? ''));
                $normalised = $phone !== '' ? Member::normalisedPhone($phone) : null;

                if ($phone !== '' && !$normalised) {
                    $skipped[] = "{$name}: \"{$phone}\" is not a valid phone number.";
                    continue;
                }

                // Already known (any of their numbers): don't register twice.
                if ($normalised && ($existing = Member::with('church', 'invitedByMember')->withPhone($normalised)->first())) {
                    $who = trim($existing->first_name . ' ' . $existing->last_name);
                    $skipped[] = $existing->member_type === 'member'
                        ? "{$name}: {$normalised} is already a member ({$who}, " . optional($existing->church)->name . ').'
                        : "{$name}: {$normalised} is already recorded ({$who}" . ($existing->invitedByMember ? ', won by ' . trim($existing->invitedByMember->first_name . ' ' . $existing->invitedByMember->last_name) : '') . ')'
                            . ($existing->removed_at ? ' They were removed from follow-up: restore them under Follow-up > Removed souls.' : '.');
                    continue;
                }

                $soul = Member::create([
                    'first_name' => trim($p['first_name']),
                    'last_name' => trim((string) ($p['last_name'] ?? '')) ?: null,
                    'phone' => $normalised,
                    'location' => trim((string) ($p['location'] ?? '')) ?: null,
                    'gender' => in_array($p['gender'] ?? null, ['male', 'female'], true) ? $p['gender'] : null,
                    'church_id' => $winner->church_id,
                    'member_type' => 'new_soul',
                    'follow_up_status' => 'new',
                    'invited_by_member_id' => $winner->id,
                    'invited_by' => $winnerName,
                    'won_on' => $wonOn,
                    'won_source' => 'evangelism',
                    'won_lat' => $where['lat'] ?? null,
                    'won_lng' => $where['lng'] ?? null,
                    'won_accuracy' => $where['accuracy'] ?? null,
                    'won_photo' => $photoPath,
                    'recorded_by' => $userId,
                ]);
                ProgramAuditLog::record('soul.won_evangelism', $soul, null, ['won_by' => $winner->id, 'won_on' => $wonOn]);
                $recorded[] = $name;
            }
        });

        if ($photoPath && !$recorded) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($photoPath);
        }

        return ['recorded' => $recorded, 'skipped' => $skipped];
    }

    /** A usable GPS point (valid latitude / longitude, not 0,0), else null. */
    public static function validLocation(?array $where): ?array
    {
        $lat = isset($where['lat']) && is_numeric($where['lat']) ? (float) $where['lat'] : null;
        $lng = isset($where['lng']) && is_numeric($where['lng']) ? (float) $where['lng'] : null;
        if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
            return null;
        }
        $accuracy = isset($where['accuracy']) && is_numeric($where['accuracy']) ? max(0, (int) round((float) $where['accuracy'])) : null;

        return ['lat' => round($lat, 7), 'lng' => round($lng, 7), 'accuracy' => $accuracy];
    }

    /** "Won by NAME" for a soul (null for members / unknown). */
    public static function wonBy(?Member $m): ?string
    {
        if (!$m) {
            return null;
        }
        if ($m->invitedByMember) {
            return trim($m->invitedByMember->first_name . ' ' . $m->invitedByMember->last_name);
        }

        return $m->invited_by ?: null;
    }
}

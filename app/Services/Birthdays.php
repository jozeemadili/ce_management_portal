<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\SmsBroadcastRecipient;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Birthdays of church members and new souls (members.date_of_birth). */
class Birthdays
{
    public const SETTING = 'birthday_sms';

    public const DEFAULTS = [
        'auto' => false,
        'time' => '07:00',
        'message' => 'Happy birthday {first_name}! We thank God for you. May this new year of your life be full of His blessings. - Christ Embassy',
        'last_sent' => null,
    ];

    public static function settings(): array
    {
        return AppSetting::get(self::SETTING, self::DEFAULTS);
    }

    /**
     * People whose birthday falls between two dates (inclusive), soonest
     * first. Feb 29 birthdays fall on Feb 28 in other years.
     *
     * @param  array<int>|null  $churchIds  null = every church
     * @return Collection<int, array{member: Member, date: Carbon, age: int|null}>
     */
    public function between(Carbon $from, Carbon $to, ?array $churchIds): Collection
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $months = [];
        for ($d = $from->copy()->startOfMonth(); $d <= $to; $d->addMonth()) {
            $months[] = (int) $d->month;
        }
        $months = array_values(array_unique($months));

        return Member::with('church:id,name')
            ->whereNotNull('date_of_birth')
            ->where('is_training', false)
            ->whereIn('member_type', ['member', 'new_soul'])
            ->when($churchIds !== null, fn ($q) => $q->whereIn('church_id', $churchIds ?: [0]))
            ->where(function ($q) use ($months) {
                foreach ($months as $m) {
                    $q->orWhereMonth('date_of_birth', $m);
                }
            })
            ->get()
            ->map(function (Member $m) use ($from, $to) {
                foreach (range($from->year, $to->year) as $year) {
                    $day = self::occurrence($m->date_of_birth, $year);
                    if ($day->betweenIncluded($from, $to)) {
                        return ['member' => $m, 'date' => $day, 'age' => $m->date_of_birth->year > 1900 ? $year - $m->date_of_birth->year : null];
                    }
                }

                return null;
            })
            ->filter()
            ->sortBy(fn ($r) => $r['date']->format('Ymd') . mb_strtolower($r['member']->first_name))
            ->values();
    }

    /** Member ids that already got a birthday SMS on the given day. */
    public static function textedOn(Carbon $day, array $memberIds): array
    {
        if (!$memberIds) {
            return [];
        }

        return SmsBroadcastRecipient::whereIn('member_id', $memberIds)
            ->whereDate('created_at', $day->toDateString())
            ->whereHas('broadcast', fn ($q) => $q->where('audience->kind', 'birthday'))
            ->pluck('member_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** One person per phone, ready for SmsBroadcaster. */
    public static function people(Collection $members): Collection
    {
        $seen = [];

        return $members->map(function (Member $m) use (&$seen) {
            $phone = SmsService::normalisePhone($m->phone);
            if (!$phone || isset($seen[$phone])) {
                return null;
            }
            $seen[$phone] = true;

            return ['member_id' => $m->id, 'first_name' => trim((string) $m->first_name), 'name' => trim($m->first_name . ' ' . $m->last_name), 'phone' => $phone];
        })->filter()->values();
    }

    private static function occurrence(Carbon $dob, int $year): Carbon
    {
        if ($dob->month === 2 && $dob->day === 29 && !Carbon::create($year)->isLeapYear()) {
            return Carbon::create($year, 2, 28)->startOfDay();
        }

        return Carbon::create($year, $dob->month, $dob->day)->startOfDay();
    }
}

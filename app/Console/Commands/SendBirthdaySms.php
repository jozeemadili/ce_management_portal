<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use App\Services\Birthdays;
use App\Services\SmsBroadcaster;
use Illuminate\Console\Command;

/**
 * Automatic birthday SMS (Communication > Birthdays). Runs often from the
 * scheduler; sends once a day, at or after the chosen time, to everyone
 * with a birthday today who hasn't had one yet.
 */
class SendBirthdaySms extends Command
{
    protected $signature = 'birthdays:send {--force : Send now even if off or already sent today}';

    protected $description = 'Send today\'s automatic birthday SMS';

    public function handle(Birthdays $birthdays, SmsBroadcaster $broadcaster): int
    {
        $s = Birthdays::settings();
        $force = (bool) $this->option('force');
        if (!$force && (!$s['auto'] || ($s['last_sent'] ?? null) === now()->toDateString() || now()->format('H:i') < $s['time'])) {
            return self::SUCCESS;
        }

        $rows = $birthdays->between(now(), now(), null);
        $already = Birthdays::textedOn(now(), $rows->pluck('member.id')->all());
        $people = Birthdays::people($rows->pluck('member')->reject(fn ($m) => in_array($m->id, $already, true)));
        AppSetting::put(Birthdays::SETTING, ['last_sent' => now()->toDateString()] + $s);

        if ($people->isEmpty()) {
            $this->info('No birthdays to text today.');

            return self::SUCCESS;
        }
        $broadcaster->create(null, null, [
            'kind' => 'birthday',
            'label' => 'Birthday SMS (automatic) - ' . now()->format('d M Y') . ' (' . $people->count() . ')',
        ], $s['message'], $people, false);
        $this->info('Birthday SMS sent to ' . $people->count() . ' people.');

        return self::SUCCESS;
    }
}

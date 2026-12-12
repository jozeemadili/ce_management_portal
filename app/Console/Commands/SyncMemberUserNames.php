<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Services\MemberUserSync;
use Illuminate\Console\Command;

/**
 * One-off: make every login's name (and email) match its member profile.
 *
 *   php artisan members:sync-user-names --dry-run   (show what would change)
 *   php artisan members:sync-user-names             (change it)
 */
class SyncMemberUserNames extends Command
{
    protected $signature = 'members:sync-user-names {--dry-run : Only show what would change}';

    protected $description = 'Copy each member profile name (and email) to the member\'s login';

    public function handle(MemberUserSync $sync): int
    {
        $dry = (bool) $this->option('dry-run');
        $changed = 0;

        Member::whereNotNull('user_id')->orderBy('id')->chunkById(200, function ($members) use ($sync, $dry, &$changed) {
            foreach ($members as $member) {
                $changes = $sync->sync($member, !$dry);
                if (!$changes) {
                    continue;
                }
                $changed++;
                $this->line(sprintf('  #%d %s %s: %s', $member->id, $member->first_name, $member->last_name,
                    collect($changes)->map(fn ($c, $f) => "{$f} \"{$c[0]}\" -> \"{$c[1]}\"")->implode(', ')));
            }
        });

        $this->info($changed . ' login(s) ' . ($dry ? 'would be updated (dry run, nothing saved).' : 'updated.'));

        return self::SUCCESS;
    }
}

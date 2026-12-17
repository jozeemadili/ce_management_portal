<?php

namespace App\Console\Commands;

use App\Http\Controllers\API\Communication\GeneralSmsController;
use App\Models\SmsBroadcast;
use Illuminate\Console\Command;

/** Updates delivery status of General SMS sent in the last 3 days (Beem has no push for local SMS). */
class CheckSmsDelivery extends Command
{
    protected $signature = 'sms:check-delivery';

    protected $description = 'Fetch delivery reports from Beem for recent General SMS';

    public function handle(): int
    {
        $checked = 0;
        SmsBroadcast::where('created_at', '>=', now()->subDays(3))
            ->whereHas('people', fn ($q) => $q->whereIn('status', ['sent', 'pending'])->whereNotNull('request_id'))
            ->orderBy('id')
            ->each(function ($b) use (&$checked) {
                $checked += GeneralSmsController::checkDelivery($b);
            });
        $this->info("Checked {$checked} message(s).");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();

        // Church services: open at start time, mark absentees when they end.
        $schedule->command('services:sync')->everyMinute()->withoutOverlapping(10);

        // General SMS: fetch delivery status from Beem (pull only).
        $schedule->command('sms:check-delivery')->everyTenMinutes()->withoutOverlapping(30);

        // Automatic birthday SMS (if switched on under Communication > Birthdays).
        $schedule->command('birthdays:send')->everyFifteenMinutes()->withoutOverlapping(30);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

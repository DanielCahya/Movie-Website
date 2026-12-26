<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Daily off-peak catalog warmup (03:00 AM) to keep popularity scores fresh
        $schedule->command('media:warm --pages=3')
            ->dailyAt('03:00')
            ->withoutOverlapping()
            ->runInBackground();

        // Lightweight periodic refresh for top trending/popular titles every 4 hours
        $schedule->command('media:warm --pages=1 --type=all')
            ->everyFourHours()
            ->withoutOverlapping()
            ->runInBackground();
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

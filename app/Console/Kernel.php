<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{

    protected $commands = [
        \App\Console\Commands\GenerateClientPayouts::class,
        \App\Console\Commands\DeleteScheduledFiles::class,
        \App\Console\Commands\ProcessAiChatBilling::class,
    ];

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('payout:client-generate')->dailyAt('00:00');
        $schedule->command('app:delete-scheduled-files')->daily();

        // Shared hosting disables proc_open, so run billing in the scheduler process.
        $schedule->call(fn (): bool => $this->call('ai-chat:process-billing') === 0)
            ->name('ai-chat:process-billing')
            ->everyMinute()
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

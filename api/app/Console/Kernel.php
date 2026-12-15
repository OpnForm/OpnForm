<?php

namespace App\Console;

use App\Service\Pdf\NotificationPdfStore;
use App\Service\Pdf\PdfCacheService;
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
     * @return void
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('forms:database-cleanup')->hourly()->withoutOverlapping();
        $schedule->command('forms:purge-expired-submissions')->hourly()->withoutOverlapping();
        $schedule->command('forms:retry-pending-submission-file-deletions')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('forms:integration-events-cleanup')->daily();
        $schedule->call(fn (): null => app(PdfCacheService::class)->cleanup())->name('prune-pdf-cache')->hourly()->withoutOverlapping();
        $schedule->call([NotificationPdfStore::class, 'pruneExpired'])->name('prune-email-pdfs')->hourly()->withoutOverlapping();
        $schedule->command('agent-drafts:purge-expired')->hourly()->withoutOverlapping();
        if (config('app.self_hosted')) {
            $schedule->command('app:scheduler-status --mode=record')->everyMinute();
            $schedule->command('telemetry:ping')->hourly();
        }
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}

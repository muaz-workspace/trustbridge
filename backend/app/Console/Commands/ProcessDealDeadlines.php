<?php

namespace App\Console\Commands;

use App\Services\DeadlineService;
use Illuminate\Console\Command;

/**
 * php artisan deals:process-deadlines
 *
 * Runs automatically every 15 minutes (see routes/console.php) when the Laravel scheduler is
 * running. Locally: `php artisan schedule:work` in its own terminal, or run this command by hand.
 */
class ProcessDealDeadlines extends Command
{
    protected $signature = 'deals:process-deadlines';

    protected $description = 'Auto-refund deals not shipped in time, auto-release deals whose inspection period ended, and send 24-hour reminders';

    public function handle(DeadlineService $deadlines): int
    {
        $result = $deadlines->run();

        $this->info(sprintf(
            'Refunded (not shipped in time): %d · Released (inspection over): %d · Failed (will retry): %d · Reminders sent: %d',
            $result['refunded'], $result['released'], $result['failed'], $result['reminded'],
        ));

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}

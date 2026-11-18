<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// TrustBridge deadlines (auto-refund if not shipped in time, auto-release after the inspection period).
// withoutOverlapping: if one run is slow (Stripe), the next one waits instead of running twice.
Schedule::command('deals:process-deadlines')->everyFifteenMinutes()->withoutOverlapping();

<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * Admin home. Same idea as the app's Home screen: a gradient header with the money numbers
 * (AdminHero), then "Needs your action" (NeedsAction), then the charts.
 * No "Dashboard" heading: the gradient header greets the admin instead.
 */
class Dashboard extends BaseDashboard
{
    public function getHeading(): string
    {
        return '';
    }

    public function getPageClasses(): array
    {
        return ['tb-dashboard']; // used by filament/theme.blade.php
    }
}

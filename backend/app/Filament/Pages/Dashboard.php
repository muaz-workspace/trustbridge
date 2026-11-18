<?php

namespace App\Filament\Pages;

use App\Filament\Support\RoleTheme;
use Filament\Pages\Dashboard as BaseDashboard;

/**
 * Admin home. Built around one question: "what is waiting for me?"
 *   Wide screens: work queue (NeedsAction, 2/3 width) + Totals (KeyNumbers, 1/3), then the two charts.
 *   Narrow screens: everything stacked, queue first.
 */
class Dashboard extends BaseDashboard
{
    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 3];
    }

    public function getSubheading(): ?string
    {
        $theme = RoleTheme::current();

        return auth()->user()->name.' · '.$theme['tag'].'. '.$theme['job'];
    }

    public function getPageClasses(): array
    {
        return ['tb-dashboard']; // used by filament/theme.blade.php
    }
}

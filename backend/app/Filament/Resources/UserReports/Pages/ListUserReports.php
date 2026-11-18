<?php

namespace App\Filament\Resources\UserReports\Pages;

use App\Filament\Resources\UserReports\UserReportResource;
use Filament\Resources\Pages\ListRecords;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;
use App\Models\UserReport;

class ListUserReports extends ListRecords
{
    protected static string $resource = UserReportResource::class;

    /** Gradient header: report queue. */
    public function getSubheading(): Htmlable
    {
        return Hero::make('Users reported by other users. Resolve with no action, a flag or a suspension.', stats: [
            Hero::stat(UserReport::where('status', UserReport::STATUS_OPEN)->count(), 'Open'),
            Hero::stat(UserReport::where('status', UserReport::STATUS_RESOLVED)->count(), 'Resolved'),
        ]);
    }
}

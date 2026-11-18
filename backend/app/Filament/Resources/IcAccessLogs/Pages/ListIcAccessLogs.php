<?php

namespace App\Filament\Resources\IcAccessLogs\Pages;

use App\Filament\Resources\IcAccessLogs\IcAccessLogResource;
use Filament\Resources\Pages\ListRecords;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;
use App\Models\IcAccessLog;

class ListIcAccessLogs extends ListRecords
{
    protected static string $resource = IcAccessLogResource::class;

    public function getSubheading(): Htmlable
    {
        return Hero::make('Every time a staff member opened someone\'s IC number, IC photos or face video. Repeat views within 5 minutes count once.', stats: [
            Hero::stat(IcAccessLog::where('created_at', '>=', today())->count(), 'Today'),
            Hero::stat(IcAccessLog::where('created_at', '>=', now()->subDays(7))->count(), 'Last 7 days'),
            Hero::stat(IcAccessLog::distinct('subject_user_id')->count('subject_user_id'), 'Users whose IC was viewed'),
        ]);
    }
}

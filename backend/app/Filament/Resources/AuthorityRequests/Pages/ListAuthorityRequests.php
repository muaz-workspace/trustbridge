<?php

namespace App\Filament\Resources\AuthorityRequests\Pages;

use App\Filament\Resources\AuthorityRequests\AuthorityRequestResource;
use App\Filament\Support\Hero;
use App\Models\AuthorityRequest;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListAuthorityRequests extends ListRecords
{
    protected static string $resource = AuthorityRequestResource::class;

    public function getSubheading(): Htmlable
    {
        return Hero::make('Official requests from the police or a court. Record a new one from the user\'s page (Authority request).', stats: [
            Hero::stat(AuthorityRequest::count(), 'Requests'),
            Hero::stat((int) AuthorityRequest::sum('export_count'), 'Exports'),
            Hero::stat(AuthorityRequest::where('created_at', '>=', now()->subDays(30))->count(), 'Last 30 days'),
        ]);
    }
}

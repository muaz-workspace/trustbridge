<?php

namespace App\Filament\Resources\DetailRequests\Pages;

use App\Filament\Resources\DetailRequests\DetailRequestResource;
use App\Filament\Support\Hero;
use App\Models\DetailRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;

class ListDetailRequests extends ListRecords
{
    protected static string $resource = DetailRequestResource::class;

    public function getSubheading(): Htmlable
    {
        return Hero::make('Users asking for the other party\'s details. Stage 1: name and phone. Stage 2: IC, only with a police report.', stats: [
            Hero::stat(DetailRequest::where('status', 'pending')->count(), 'Waiting'),
            Hero::stat(DetailRequest::where('status', 'approved')->count(), 'Released'),
        ]);
    }

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Waiting')->modifyQueryUsing(fn ($query) => $query->where('status', 'pending')),
            'decided' => Tab::make('Decided')->modifyQueryUsing(fn ($query) => $query->where('status', '!=', 'pending')),
        ];
    }
}

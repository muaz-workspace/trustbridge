<?php

namespace App\Filament\Resources\Disputes\Pages;

use App\Filament\Resources\Disputes\DisputeResource;
use Filament\Resources\Pages\ListRecords;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;
use App\Models\Dispute;

class ListDisputes extends ListRecords
{
    protected static string $resource = DisputeResource::class;

    /** Gradient header: open disputes and how past ones were decided. */
    public function getSubheading(): Htmlable
    {
        return Hero::make('Read both sides and their evidence, then refund the buyer or release to the seller.', stats: [
            Hero::stat(Dispute::where('status', Dispute::STATUS_OPEN)->count(), 'Open'),
            Hero::stat(Dispute::where('decision', Dispute::DECISION_REFUND)->count(), 'Refunded to buyer'),
            Hero::stat(Dispute::where('decision', Dispute::DECISION_RELEASE)->count(), 'Released to seller'),
        ]);
    }
}

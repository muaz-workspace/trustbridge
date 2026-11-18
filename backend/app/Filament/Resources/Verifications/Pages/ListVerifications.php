<?php

namespace App\Filament\Resources\Verifications\Pages;

use App\Filament\Resources\Verifications\VerificationResource;
use Filament\Resources\Pages\ListRecords;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;
use App\Models\Verification;

class ListVerifications extends ListRecords
{
    protected static string $resource = VerificationResource::class;

    /** Gradient header: what this page is for + the queue numbers. */
    public function getSubheading(): Htmlable
    {
        $count = fn (string $status) => Verification::where('status', $status)->count();

        return Hero::make('Check the IC photos and face video, then approve or reject.', stats: [
            Hero::stat($count(Verification::STATUS_PENDING), 'Waiting for review'),
            Hero::stat($count(Verification::STATUS_APPROVED), 'Approved'),
            Hero::stat($count(Verification::STATUS_REJECTED), 'Rejected'),
        ]);
    }
}

<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\ListRecords;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;
use App\Models\User;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    /** Gradient header: user numbers (staff accounts not counted). */
    public function getSubheading(): Htmlable
    {
        $users = fn () => User::where('role', User::ROLE_USER)->whereNull('account_deleted_at');

        return Hero::make('Everyone with a TrustBridge account. Open a user to see every detail.', stats: [
            Hero::stat($users()->count(), 'Users'),
            Hero::stat($users()->where('verification_status', User::VERIFICATION_VERIFIED)->count(), 'Verified'),
            Hero::stat($users()->where('account_status', User::ACCOUNT_FLAGGED)->count(), 'Flagged'),
            Hero::stat($users()->where('account_status', User::ACCOUNT_SUSPENDED)->count(), 'Suspended'),
        ]);
    }
}

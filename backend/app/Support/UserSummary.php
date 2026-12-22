<?php

namespace App\Support;

use App\Models\Deal;
use App\Models\User;

/**
 * The numbers on the Home screen: deal counts and where the user's money is.
 * Used by GET /api/me/summary (app) and the web app's Home page.
 */
class UserSummary
{
    public static function for(User $user): array
    {
        $held = Deal::HELD_STATUSES; // paid, not yet released or refunded
        $asBuyer = Deal::where('buyer_id', $user->id);
        $asSeller = Deal::where('seller_id', $user->id);

        return [
            'buying' => (clone $asBuyer)->count(),
            'selling' => (clone $asSeller)->count(),
            'completed' => Deal::where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
                ->where('status', Deal::STATUS_COMPLETED)->count(),
            // As buyer: my money held safely by TrustBridge right now
            'held_for_my_purchases' => number_format((float) (clone $asBuyer)->whereIn('status', $held)->sum('price'), 2, '.', ''),
            // As seller: paid by the buyer, not yet transferred to my bank
            'waiting_to_be_paid_to_me' => number_format((float) (clone $asSeller)
                ->where(fn ($q) => $q->whereIn('status', $held)
                    ->orWhere(fn ($q) => $q->where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at')))
                ->sum('price'), 2, '.', ''),
            'unread_notifications' => $user->inboxMessages()->whereNull('read_at')->count(),
            'paid_out_to_me' => number_format((float) (clone $asSeller)->whereNotNull('seller_paid_at')->sum('price'), 2, '.', ''),
        ];
    }
}

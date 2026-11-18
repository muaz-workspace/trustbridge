<?php

namespace App\Events;

use App\Models\Deal;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The admin recorded the bank transfer to the seller.
 *
 * ShouldDispatchAfterCommit: listeners only run after the database transaction is saved,
 * so a rolled-back action never sends a notification.
 */
class SellerPaidOut implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public Deal $deal,
    ) {}
}

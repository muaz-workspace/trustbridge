<?php

namespace App\Events;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal moved from one status to another (fired by DealStateMachine).
 *
 * ShouldDispatchAfterCommit: listeners only run after the database transaction is saved,
 * so a rolled-back action never sends a notification.
 */
class DealStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public Deal $deal,
        public ?string $from,
        public string $to,
        public ?User $actor, // null = system / Stripe
    ) {}
}

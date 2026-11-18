<?php

namespace App\Events;

use App\Models\Verification;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An admin approved or rejected a verification request.
 *
 * ShouldDispatchAfterCommit: listeners only run after the database transaction is saved,
 * so a rolled-back action never sends a notification.
 */
class VerificationReviewed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public Verification $verification,
    ) {}
}

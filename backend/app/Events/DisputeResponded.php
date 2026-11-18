<?php

namespace App\Events;

use App\Models\Dispute;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The seller added their side to a dispute.
 *
 * ShouldDispatchAfterCommit: listeners only run after the database transaction is saved,
 * so a rolled-back action never sends a notification.
 */
class DisputeResponded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public Dispute $dispute,
    ) {}
}

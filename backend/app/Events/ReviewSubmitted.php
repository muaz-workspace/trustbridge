<?php

namespace App\Events;

use App\Models\Review;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Someone rated the other party of a deal. */
class ReviewSubmitted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Review $review) {}
}

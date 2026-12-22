<?php

namespace App\Services;

use App\Events\ReviewSubmitted;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/** A party rates the other party once, after the deal is COMPLETED or REFUNDED. Used by the API and the web app. */
class ReviewService
{
    public function submit(Deal $deal, User $user, int $rating, ?string $comment): Review
    {
        if (! $deal->isParty($user)) {
            throw new BusinessRuleException('You are not part of this deal.', 'NOT_A_PARTY', 403);
        }
        if (! in_array($deal->status, Deal::REVIEWABLE_STATUSES, true)) {
            throw new BusinessRuleException('You can rate the other party after the deal is completed or refunded.', 'DEAL_NOT_FINISHED');
        }

        try {
            $review = Review::create([
                'deal_id' => $deal->id,
                'reviewer_id' => $user->id,
                'reviewee_id' => $deal->roleOf($user) === 'buyer' ? $deal->seller_id : $deal->buyer_id,
                'rating' => $rating,
                'comment' => $comment,
            ]);
        } catch (UniqueConstraintViolationException) { // the UNIQUE(deal_id, reviewer_id) index
            throw new BusinessRuleException('You have already rated this deal.', 'ALREADY_REVIEWED');
        }

        ReviewSubmitted::dispatch($review);

        return $review;
    }
}

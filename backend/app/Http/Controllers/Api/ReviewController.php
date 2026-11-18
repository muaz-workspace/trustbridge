<?php

namespace App\Http\Controllers\Api;

use App\Events\ReviewSubmitted;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\DealResource;
use App\Models\Deal;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /** POST /api/deals/{deal}/review  { rating: 1-5, comment? } - rate the other party, once. */
    public function store(Request $request, Deal $deal): DealResource
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);
        $user = $request->user();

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
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) { // the UNIQUE(deal_id, reviewer_id) index
            throw new BusinessRuleException('You have already rated this deal.', 'ALREADY_REVIEWED');
        }

        ReviewSubmitted::dispatch($review);

        return new DealResource($deal->load(DealController::DETAIL_RELATIONS));
    }
}

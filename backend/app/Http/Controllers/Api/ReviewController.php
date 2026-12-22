<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DealResource;
use App\Models\Deal;
use App\Services\ReviewService;
use App\Support\DealRules;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /** POST /api/deals/{deal}/review  { rating: 1-5, comment? } - rate the other party, once. */
    public function store(Request $request, Deal $deal, ReviewService $reviews): DealResource
    {
        $data = $request->validate(DealRules::review());

        $reviews->submit($deal, $request->user(), (int) $data['rating'], $data['comment'] ?? null);

        return new DealResource($deal->load(DealController::DETAIL_RELATIONS));
    }
}

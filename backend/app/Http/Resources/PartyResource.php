<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The OTHER person in a deal, as shown to a user. Only public info:
 * no email, no phone, no Stripe id.
 */
class PartyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar_url' => $this->avatarUrl(),
            'is_verified' => $this->isVerified(), // "Verified" badge in the app
            'is_flagged' => $this->isFlagged(),   // red "Flagged by admin" warning in the app
            'rating' => $this->ratingSummary(),   // { average: 4.8, count: 12 } from past deals
            'area' => $this->location_area,       // from the phone's GPS (AreaResolver), e.g. "Kajang, Selangor" (or null)
            'area_updated_at' => $this->location_updated_at, // when it was detected (app shows "2 days ago")
        ];
    }
}

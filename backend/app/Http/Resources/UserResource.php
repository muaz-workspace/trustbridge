<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The JSON shape of a user that the Android app receives.
 * We choose the fields here so we never leak password, tokens or bank details by accident.
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,                                   // +60123456789
            'phone_display' => \App\Support\Phone::pretty($this->phone), // +60 12-345 6789
            'avatar_url' => $this->avatarUrl(),
            'name_locked' => $this->isVerified(), // name must match the IC once verified
            'verification_status' => $this->verification_status, // unverified / pending / verified / rejected
            'account_status' => $this->account_status,           // active / flagged / suspended
            'payout_ready' => $this->hasPayoutReady(), // has bank details, so may sell
            'location_area' => $this->location_area,             // "Kajang, Selangor" from GPS (coordinates never stored)
            'location_updated_at' => $this->location_updated_at,
            'created_at' => $this->created_at,
        ];
    }
}

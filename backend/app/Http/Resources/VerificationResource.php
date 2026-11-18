<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the app sees about a verification request.
 * File paths are NOT included, and the IC number is masked.
 */
class VerificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,               // pending / approved / rejected
            'full_name' => $this->full_name,
            'ic_number' => $this->maskedIcNumber(),
            'liveness_challenge' => $this->liveness_challenge,
            'reject_reason' => $this->reject_reason, // shown to the user so they can fix and resubmit
            'submitted_at' => $this->created_at,
            'reviewed_at' => $this->reviewed_at,
        ];
    }
}

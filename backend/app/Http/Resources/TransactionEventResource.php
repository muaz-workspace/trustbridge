<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One step in the deal's status timeline. */
class TransactionEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'from_status' => $this->from_status,
            'to_status' => $this->to_status,
            'note' => $this->note,
            'actor' => $this->actor?->name ?? 'System', // null actor = system / Stripe
            'at' => $this->created_at,
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Shipping details added by the seller (one per deal). */
class Shipment extends Model
{
    protected $fillable = [
        'deal_id',
        'courier',
        'tracking_number',
        'serial_number',
        'proof_photo_path',
        'shipped_at',
    ];

    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }
}

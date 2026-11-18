<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A Stripe webhook event we already processed.
 * Used to ignore duplicate webhooks (Stripe can send the same event more than once).
 */
class StripeEvent extends Model
{
    // This table has processed_at instead of created_at / updated_at.
    public $timestamps = false;

    protected $fillable = [
        'stripe_event_id',
        'type',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }
}

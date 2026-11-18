<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit log row: deal moved from one status to another.
 * Written only by App\Services\DealStateMachine.
 */
class TransactionEvent extends Model
{
    // This table only has created_at (rows are never updated).
    public const UPDATED_AT = null;

    protected $fillable = [
        'deal_id',
        'actor_id',
        'from_status',
        'to_status',
        'note',
    ];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /** The user who caused the change, or null when it was the system / Stripe webhook. */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

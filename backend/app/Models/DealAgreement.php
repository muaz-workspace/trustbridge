<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** During a dispute: one party proposes an outcome, the other accepts or declines. The admin still decides. */
class DealAgreement extends Model
{
    public const OUTCOMES = ['refund', 'release', 'refund_after_return'];

    public const LABELS = ['refund' => 'full refund to the buyer', 'release' => 'release the money to the seller', 'refund_after_return' => 'refund after the item is sent back'];

    protected $fillable = ['deal_id', 'proposed_by', 'outcome', 'note', 'status'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }
}

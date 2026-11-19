<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An admin's question to the buyer or seller in a dispute, and their answer (DisputeService::askForEvidence). */
class EvidenceRequest extends Model
{
    public const PARTIES = ['buyer', 'seller'];

    protected $fillable = ['dispute_id', 'party', 'question', 'requested_by'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isOpen(): bool
    {
        return $this->answered_at === null;
    }
}

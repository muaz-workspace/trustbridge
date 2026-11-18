<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One evidence photo uploaded by the buyer or the seller for a dispute. */
class DisputeEvidence extends Model
{
    // Laravel would guess "dispute_evidences", so we set the table name ourselves.
    protected $table = 'dispute_evidence';

    protected $fillable = [
        'dispute_id',
        'user_id',
        'path',
    ];

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }

    /** Who uploaded it. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dispute raised by the buyer (one per deal). The admin decides
 * full refund or full release.
 */
class Dispute extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_RESOLVED = 'resolved';

    public const DECISION_REFUND = 'refund';
    public const DECISION_RELEASE = 'release';
    // The buyer sends the item back first; the refund happens when it arrives (see DisputeService).
    public const DECISION_REFUND_AFTER_RETURN = 'refund_after_return';

    public const REASONS = ['not_received', 'not_as_described', 'damaged', 'fake', 'other'];

    protected $fillable = [
        'deal_id',
        'raised_by',
        'reason',
        'description',
        'seller_response',
        'status',
        'decision',
        'decision_reason',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'return_shipped_at' => 'datetime',
            'return_problem_at' => 'datetime',
            'return_reminder_sent_at' => 'datetime',
            'return_check_reminder_sent_at' => 'datetime',
            'police_hold_at' => 'datetime',
            'police_reminder_sent_at' => 'datetime',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /** The buyer who raised the dispute. */
    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    /** The admin who decided it. */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Photos from both buyer and seller. */
    /** Police reports / results uploaded during a police hold, oldest first. */
    public function policeReports(): HasMany
    {
        return $this->hasMany(PoliceReport::class)->orderBy('id');
    }

    /** The admin is waiting for police reports before deciding (money stays held). */
    public function isOnPoliceHold(): bool
    {
        return $this->status === self::STATUS_OPEN && $this->police_hold_at !== null;
    }

    /** Admin questions to the buyer / seller ("ask for more evidence"), oldest first. */
    public function evidenceRequests(): HasMany
    {
        return $this->hasMany(EvidenceRequest::class)->orderBy('id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(DisputeEvidence::class);
    }
}

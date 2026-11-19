<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user asks the admin for the other party's details (stage 1 name + phone, stage 2 IC). DetailRequestService. */
class DetailRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    /** Released details are shown to the requester for this many days. */
    public const SHOW_DAYS = 30;

    protected $fillable = ['deal_id', 'requester_id', 'subject_id', 'stage', 'reason', 'police_report_number', 'police_report_path'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'expires_at' => 'datetime', 'stage' => 'integer'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Approved and not expired: the requester may see the released details. */
    public function isReleased(): bool
    {
        return $this->status === self::STATUS_APPROVED && $this->expires_at?->isFuture();
    }
}

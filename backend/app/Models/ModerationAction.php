<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One flag / unflag / suspend / unsuspend action by an admin, with reason. */
class ModerationAction extends Model
{
    // This table only has created_at.
    public const UPDATED_AT = null;

    public const ACTIONS = ['flag', 'unflag', 'suspend', 'unsuspend'];

    protected $fillable = [
        'user_id',
        'admin_id',
        'action',
        'reason',
        'dispute_id',
    ];

    /** The user who was moderated. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /** Optional: the dispute that led to this action. */
    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }
}

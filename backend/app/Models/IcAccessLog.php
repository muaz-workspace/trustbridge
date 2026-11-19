<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time an admin looked at someone's IC data (number, IC photos or face video).
 * Written by IcAccessLogger. Read-only: nobody can edit or delete these rows from the admin panel.
 */
class IcAccessLog extends Model
{
    public const UPDATED_AT = null; // rows are never updated

    public const ACTIONS = [
        'viewed_user_identity' => 'Opened user page (IC number visible)',
        'viewed_verification' => 'Opened verification review',
        'opened_ic_front' => 'Opened IC front photo',
        'opened_ic_back' => 'Opened IC back photo',
        'opened_face_video' => 'Played face video',
        'disclosed_to_authority' => 'Released to authorities (PDF)',
        'disclosed_to_user' => 'Released IC to the other party (details request, stage 2)',
    ];

    protected $fillable = ['admin_id', 'subject_user_id', 'verification_id', 'action', 'ip_address'];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /** Null when the user was removed completely (the log row stays). */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(Verification::class);
    }
}

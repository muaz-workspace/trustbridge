<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit row: an admin deleted a user account (see UserDeletionService). */
class AccountDeletion extends Model
{
    protected $fillable = ['former_user_id', 'method', 'reason', 'deals_kept', 'deals_cancelled', 'admin_id'];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}

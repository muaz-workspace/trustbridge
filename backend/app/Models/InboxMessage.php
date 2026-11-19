<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One notification kept in a user's in-app inbox (every push is also saved here). */
class InboxMessage extends Model
{
    protected $fillable = ['user_id', 'title', 'body', 'deal_id', 'screen', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

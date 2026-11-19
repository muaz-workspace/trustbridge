<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One chat message between the buyer and seller of a deal (user_id null = a system line). */
class DealMessage extends Model
{
    protected $fillable = ['deal_id', 'user_id', 'body', 'photo_path'];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A party's police report (or the police result) uploaded while a dispute is on police hold. */
class PoliceReport extends Model
{
    public const KIND_REPORT = 'report';
    public const KIND_RESULT = 'result';

    protected $fillable = ['dispute_id', 'user_id', 'kind', 'report_number', 'file_path', 'note'];

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

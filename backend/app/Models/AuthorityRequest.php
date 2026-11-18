<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An official request from the authorities for one user's data (see AuthorityDisclosureService). */
class AuthorityRequest extends Model
{
    public const AGENCIES = [
        'pdrm' => 'PDRM (police)',
        'pdrm_ccid' => 'PDRM CCID (commercial crime)',
        'mcmc' => 'MCMC',
        'court' => 'Court order',
        'other' => 'Other authority',
    ];

    protected $fillable = [
        'subject_user_id', 'deal_id', 'agency', 'report_number', 'request_reference',
        'officer_name', 'officer_id', 'received_on', 'notes', 'admin_id',
    ];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'last_exported_at' => 'datetime'];
    }

    /** Null when the user was removed completely (the request record stays). */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}

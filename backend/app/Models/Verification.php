<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One identity verification attempt: IC front, IC back and a face video.
 * Reviewed by an admin in Filament.
 */
class Verification extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'user_id',
        'full_name',
        'ic_number',          // encrypted (see casts)
        'ic_front_path',
        'ic_back_path',
        'face_video_path',
        'liveness_challenge',
        'ic_photo_number',    // encrypted: IC number the phone read from the IC front photo
        'ic_photo_check',     // match / mismatch / unreadable (null = old app, not checked)
        'ic_photo_problem',   // unreadable because: blurry / dark / glare / not_found
        'status',
        'reject_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            // Stored encrypted with APP_KEY; Laravel decrypts it automatically when the app reads it.
            // Someone with only the database (a dump, a leaked backup) sees random text, not the IC number.
            'ic_number' => 'encrypted',
            'ic_photo_number' => 'encrypted',
        ];
    }

    public const PHOTO_PROBLEMS = ['blurry', 'dark', 'glare', 'not_found'];

    /**
     * Compare the number read from the photo with the typed one (digits only), on the SERVER:
     * the phone sends only what it read, never the verdict, so a wrong "match" cannot be sent.
     */
    public static function photoCheck(?string $readNumber, string $typedNumber): ?string
    {
        if ($readNumber === null) {
            return null;
        }
        $digits = fn (string $s) => preg_replace('/\D/', '', $s);

        return $digits($readNumber) === $digits($typedNumber) ? 'match' : 'mismatch';
    }

    protected static function booted(): void
    {
        // Keep the search hash in step with the IC number.
        static::saving(function (Verification $v) {
            if ($v->isDirty('ic_number')) {
                $v->ic_number_hash = $v->ic_number === null ? null : self::icHash($v->ic_number);
            }
        });
    }

    /**
     * Search key for an IC number: HMAC-SHA256 of its 12 digits, keyed with APP_KEY.
     * "900101-14-5678" and "900101145678" give the same hash, so admins can type either.
     * One-way: the IC number cannot be worked out from the hash without the key.
     */
    public static function icHash(string $icNumber): string
    {
        return hash_hmac('sha256', preg_replace('/\D/', '', $icNumber), (string) config('app.key'));
    }

    /** Filament search: find verifications with exactly this IC number (full number only). */
    public function scopeWhereIcNumber($query, string $search)
    {
        return $query->where('ic_number_hash', self::icHash($search));
    }

    /** "******-**-5678" for lists, where the full number is not needed. */
    public function maskedIcNumber(): string
    {
        return '******-**-'.substr((string) $this->ic_number, -4);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The admin who approved or rejected it. */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

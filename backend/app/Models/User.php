<?php

namespace App\Models;

use App\Support\Phone;
use App\Support\SignedLink;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A TrustBridge account. There is no separate "buyer" or "seller" account:
 * the same user can be the buyer in one deal and the seller in another.
 */
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    // role
    public const ROLE_USER = 'user';

    public const ROLE_ADMIN = 'admin';

    // admin_role (staff only, see AppServiceProvider for what each role may do)
    public const ADMIN_SUPER = 'super';

    public const ADMIN_REVIEWER = 'reviewer';

    public const ADMIN_FINANCE = 'finance';

    public const ADMIN_ROLES = [
        self::ADMIN_SUPER => 'Admin',
        self::ADMIN_REVIEWER => 'Reviewer (trust & safety)',
        self::ADMIN_FINANCE => 'Finance',
    ];

    // verification_status
    public const VERIFICATION_UNVERIFIED = 'unverified';

    public const VERIFICATION_PENDING = 'pending';

    public const VERIFICATION_VERIFIED = 'verified';

    public const VERIFICATION_REJECTED = 'rejected';

    // account_status
    public const ACCOUNT_ACTIVE = 'active';

    public const ACCOUNT_FLAGGED = 'flagged';

    public const ACCOUNT_SUSPENDED = 'suspended';

    /**
     * Only these can be filled with User::create([...]).
     * role, verification_status, account_status and payout_* are NOT here on purpose:
     * a user must never be able to make themselves admin or verified through a request.
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'payout_account_number',
        'google_id',
    ];

    /** Phone numbers are always saved as +60123456789, whatever format was typed (App\Support\Phone). */
    protected function phone(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value === null ? null : (Phone::normalize($value) ?? $value),
        );
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            // Stored encrypted with APP_KEY: someone who copies the database cannot read it.
            'payout_account_number' => 'encrypted',
            'account_deleted_at' => 'datetime',
            'location_updated_at' => 'datetime',
        ];
    }

    // ---------- Relationships ----------

    /** All verification attempts (a rejected user can resubmit). */
    public function verifications(): HasMany
    {
        return $this->hasMany(Verification::class);
    }

    /** The most recent verification attempt. */
    public function latestVerification(): HasOne
    {
        return $this->hasOne(Verification::class)->latestOfMany();
    }

    /** Deals where this user is the seller. */
    public function dealsAsSeller(): HasMany
    {
        return $this->hasMany(Deal::class, 'seller_id');
    }

    /** Deals where this user is the buyer. */
    public function dealsAsBuyer(): HasMany
    {
        return $this->hasMany(Deal::class, 'buyer_id');
    }

    /** Signed link to the profile photo (valid 60 minutes), or null. See Api\\ProfileController::avatar. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path
            ? SignedLink::make('files.avatar', ['user' => $this->id, 'v' => md5($this->avatar_path)])
            : null;
    }

    /**
     * May $viewer open this user's public profile? Only people who have a reason to:
     * they share a deal, or this user created an open deal (someone previewing it with the code).
     * This stops anyone from browsing every user's profile by changing the id in the URL.
     */
    public function profileVisibleTo(User $viewer): bool
    {
        if ($viewer->id === $this->id || $viewer->isAdmin()) {
            return true;
        }

        $sharedDeal = Deal::where(fn ($q) => $q->where('seller_id', $this->id)->orWhere('buyer_id', $this->id))
            ->where(fn ($q) => $q->where('seller_id', $viewer->id)->orWhere('buyer_id', $viewer->id))
            ->exists();

        $openDeal = Deal::where('creator_id', $this->id)->where('status', Deal::STATUS_PENDING_ACCEPTANCE)->exists();

        return $sharedDeal || $openDeal;
    }

    /** Reviews other people wrote about this user. */
    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewee_id');
    }

    /** ['average' => 4.8, 'count' => 12]; average null when nobody has rated them yet. */
    public function ratingSummary(): array
    {
        $row = $this->reviewsReceived()->selectRaw('AVG(rating) as average, COUNT(*) as count')->first();

        return [
            'average' => $row->count > 0 ? round((float) $row->average, 1) : null,
            'count' => (int) $row->count,
        ];
    }

    /** Notifications saved for this user's in-app inbox. */
    public function inboxMessages(): HasMany
    {
        return $this->hasMany(InboxMessage::class);
    }

    /** Phones this user receives push notifications on. */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /** Reports other users made about this user. */
    public function reportsReceived(): HasMany
    {
        return $this->hasMany(UserReport::class, 'reported_user_id');
    }

    /** Reports this user made about others. */
    public function reportsFiled(): HasMany
    {
        return $this->hasMany(UserReport::class, 'reporter_id');
    }

    /** Every deal this user is in (as buyer or seller), newest first. Not a relation: two foreign keys. */
    public function allDeals(): Builder
    {
        return Deal::query()
            ->where(fn ($q) => $q->where('buyer_id', $this->id)->orWhere('seller_id', $this->id))
            ->latest();
    }

    /** Flag / suspend history for this user. */
    public function moderationActions(): HasMany
    {
        return $this->hasMany(ModerationAction::class);
    }

    // ---------- Helpers ----------

    /** Filament asks this before letting someone into /admin. Only admins may enter. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin();
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** Staff member with one of these admin roles? e.g. hasAdminRole(['super', 'finance']) */
    public function hasAdminRole(array $roles): bool
    {
        return $this->isAdmin() && in_array($this->admin_role, $roles, true);
    }

    public function isVerified(): bool
    {
        return $this->verification_status === self::VERIFICATION_VERIFIED;
    }

    public function isFlagged(): bool
    {
        return $this->account_status === self::ACCOUNT_FLAGGED;
    }

    /** Deleted by an admin; personal data wiped, the row is kept only for old deals. */
    public function isDeleted(): bool
    {
        return $this->account_deleted_at !== null;
    }

    public function isSuspended(): bool
    {
        return $this->account_status === self::ACCOUNT_SUSPENDED;
    }

    /**
     * Can this user be the seller in a deal? (CLAUDE.md core rule 3)
     * They must have bank details saved, so the admin knows where to send the money.
     */
    public function hasPayoutReady(): bool
    {
        return $this->payout_bank_name !== null
            && $this->payout_account_holder !== null
            && $this->payout_account_number !== null;
    }

    /**
     * Was the GPS location detected recently? Needed to create or join a deal, so the other party
     * sees where this person really is now (not where they were months ago).
     */
    public function hasFreshLocation(): bool
    {
        return $this->location_area !== null
            && $this->location_updated_at !== null
            && $this->location_updated_at->gte(now()->subMinutes(config('trustbridge.location_max_age_minutes')));
    }

    /** Seller bank details (app and web app). The account number is encrypted by the model cast. */
    public function savePayoutDetails(string $bankName, string $accountHolder, string $accountNumber): void
    {
        $this->payout_bank_name = $bankName;
        $this->payout_account_holder = $accountHolder;
        $this->payout_account_number = $accountNumber;
        $this->save();
    }

    /** e.g. "******5566" - safe to show in the app and admin lists. */
    public function maskedPayoutAccountNumber(): ?string
    {
        if ($this->payout_account_number === null) {
            return null;
        }

        return str_repeat('*', max(strlen($this->payout_account_number) - 4, 0)).substr($this->payout_account_number, -4);
    }
}

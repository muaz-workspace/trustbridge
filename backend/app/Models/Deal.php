<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * An escrow deal between one seller and one buyer.
 *
 * IMPORTANT: do not change `status` directly in controllers.
 * All status changes go through App\Services\DealStateMachine (Step 4).
 */
class Deal extends Model
{
    use HasFactory;

    // Deal states (see CLAUDE.md / DESIGN.md section 4)
    public const STATUS_PENDING_ACCEPTANCE = 'PENDING_ACCEPTANCE';

    public const STATUS_AWAITING_PAYMENT = 'AWAITING_PAYMENT';

    public const STATUS_PAYMENT_PENDING = 'PAYMENT_PENDING';

    public const STATUS_FUNDS_HELD = 'FUNDS_HELD';

    public const STATUS_SHIPPED = 'SHIPPED';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_DISPUTED = 'DISPUTED';

    public const STATUS_REFUNDED = 'REFUNDED';

    public const STATUS_CANCELLED = 'CANCELLED';

    // "Refund after return" (admin dispute decision): money still held while the item travels back.
    public const STATUS_RETURN_REQUESTED = 'RETURN_REQUESTED'; // buyer must send the item back

    public const STATUS_RETURN_SHIPPED = 'RETURN_SHIPPED';     // sent back, seller checks it

    /** All eleven states, in the order a deal normally moves through them. */
    public const STATUSES = [
        self::STATUS_PENDING_ACCEPTANCE,
        self::STATUS_AWAITING_PAYMENT,
        self::STATUS_PAYMENT_PENDING,
        self::STATUS_FUNDS_HELD,
        self::STATUS_SHIPPED,
        self::STATUS_COMPLETED,
        self::STATUS_DISPUTED,
        self::STATUS_RETURN_REQUESTED,
        self::STATUS_RETURN_SHIPPED,
        self::STATUS_REFUNDED,
        self::STATUS_CANCELLED,
    ];

    /** Final states: nothing can happen after these. */
    public const FINAL_STATUSES = [
        self::STATUS_COMPLETED,
        self::STATUS_REFUNDED,
        self::STATUS_CANCELLED,
    ];

    /** Money is held by Stripe in these states (paid, not yet refunded or released). */
    public const HELD_STATUSES = [
        self::STATUS_FUNDS_HELD,
        self::STATUS_SHIPPED,
        self::STATUS_DISPUTED,
        self::STATUS_RETURN_REQUESTED,
        self::STATUS_RETURN_SHIPPED,
    ];

    /**
     * `status`, the stripe_* ids and the seller_paid_* fields are NOT fillable: they are only
     * set by the state machine and the payment code, never from user input.
     */
    protected $fillable = [
        'code',
        'creator_id',
        'seller_id',
        'buyer_id',
        'title',
        'description',
        'category',
        'item_condition',
        'price',
        'inspection_days',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'inspection_days' => 'integer',
            'accepted_at' => 'datetime',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'completed_at' => 'datetime',
            'seller_paid_at' => 'datetime',
            'ship_reminder_sent_at' => 'datetime',
            'inspection_reminder_sent_at' => 'datetime',
        ];
    }

    // ---------- Relationships ----------

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(DealPhoto::class);
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class);
    }

    /** Chat between buyer and seller (DealChatService). Callers sort it (latest('id') for the newest). */
    public function messages(): HasMany
    {
        return $this->hasMany(DealMessage::class);
    }

    /** Proposals to settle a dispute ("we both agree: refund"). */
    public function agreements(): HasMany
    {
        return $this->hasMany(DealAgreement::class);
    }

    public function dispute(): HasOne
    {
        return $this->hasOne(Dispute::class);
    }

    /** The admin who recorded the bank transfer to the seller. */
    public function sellerPaidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_paid_by');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** Status history (timeline), oldest first. */
    public function events(): HasMany
    {
        return $this->hasMany(TransactionEvent::class)->orderBy('created_at')->orderBy('id');
    }

    // ---------- Helpers ----------

    /** Price in sen (cents) as an integer, which is what Stripe expects. RM4500.50 -> 450050 */
    public function amountInCents(): int
    {
        return (int) round(((float) $this->price) * 100);
    }

    /**
     * Idempotency key for a Stripe call that moves money (CLAUDE.md core rule 7).
     * If the same request is sent twice (retry, double tap), Stripe returns the first result
     * instead of doing it again. Stripe remembers keys for 24 hours, so we add the random deal
     * code: deal ids restart at 1 after "migrate:fresh", codes do not repeat.
     * e.g. "deal-7-K7P2QX-refund"
     */
    public function idempotencyKey(string $action): string
    {
        return "deal-{$this->id}-{$this->code}-{$action}";
    }

    /** COMPLETED but the admin has not recorded the bank transfer to the seller yet. */
    public function isSellerPayoutPending(): bool
    {
        return $this->status === self::STATUS_COMPLETED && $this->seller_paid_at === null;
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }

    /** True if the user is the buyer or the seller of this deal. */
    public function isParty(User $user): bool
    {
        return $user->id === $this->seller_id || $user->id === $this->buyer_id;
    }

    /** The role nobody has taken yet: 'buyer', 'seller' or null if both are filled. */
    public function openRole(): ?string
    {
        if ($this->seller_id === null) {
            return 'seller';
        }

        if ($this->buyer_id === null) {
            return 'buyer';
        }

        return null;
    }

    /** 'buyer', 'seller' or null if the user is not in this deal. */
    public function roleOf(User $user): ?string
    {
        return match ($user->id) {
            $this->seller_id => 'seller',
            $this->buyer_id => 'buyer',
            default => null,
        };
    }

    /** End of the buyer's inspection period (null until shipped). After this the deal is auto-released. */
    public function inspectionEndsAt(): ?Carbon
    {
        return $this->shipped_at?->copy()->addDays($this->inspection_days);
    }

    /** Seller must ship before this (null until paid). After this the buyer is auto-refunded. */
    public function shipBy(): ?Carbon
    {
        return $this->paid_at?->copy()->addDays(config('trustbridge.dispatch_days'));
    }

    /** RETURN_REQUESTED: the buyer must send the item back before this, else the money goes to the seller. */
    public function returnDueAt(): ?Carbon
    {
        return $this->status === self::STATUS_RETURN_REQUESTED
            ? $this->dispute?->decided_at?->copy()->addDays(config('trustbridge.return_days'))
            : null;
    }

    /** RETURN_SHIPPED: the seller must confirm or report a problem before this, else the buyer is refunded. */
    public function returnCheckEndsAt(): ?Carbon
    {
        return $this->status === self::STATUS_RETURN_SHIPPED
            ? $this->dispute?->return_shipped_at?->copy()->addDays(config('trustbridge.return_check_days'))
            : null;
    }

    /** Deals that ended after money was involved can be rated by both parties. */
    public const REVIEWABLE_STATUSES = [self::STATUS_COMPLETED, self::STATUS_REFUNDED];

    public function canBeReviewedBy(User $user): bool
    {
        return in_array($this->status, self::REVIEWABLE_STATUSES, true)
            && $this->isParty($user)
            && ! $this->reviews()->where('reviewer_id', $user->id)->exists();
    }

    /** Buyer may still raise a dispute: SHIPPED and within inspection_days of shipped_at. */
    public function isWithinInspectionPeriod(): bool
    {
        return $this->shipped_at !== null
            && now()->lessThanOrEqualTo($this->shipped_at->copy()->addDays($this->inspection_days));
    }

    /** The buyer has uploaded the unboxing video (needed before confirm or dispute). */
    public function hasUnboxingVideo(): bool
    {
        return $this->shipment?->unboxing_video_path !== null;
    }

    /**
     * Which action buttons the app should show this user right now.
     *
     * This is only a HINT for the app's UI. Every endpoint checks the rules again on the
     * server, so a hacked app that shows a hidden button still cannot do the action.
     * (ship / dispute / respond endpoints are built in Step 6.)
     */
    public function actionsFor(User $user): array
    {
        $role = $this->roleOf($user);

        if ($role === null) {
            return [];
        }

        if ($this->canBeReviewedBy($user)) {
            return ['review'];
        }

        // The admin asked me a question about the dispute and I have not answered yet.
        $answer = $this->status === self::STATUS_DISPUTED
            && $this->dispute?->evidenceRequests->contains(fn ($r) => $r->party === $role && $r->isOpen())
            ? ['answer_request'] : [];
        // Police hold: upload my police report, then later the police result.
        $police = $this->status === self::STATUS_DISPUTED && $this->dispute?->isOnPoliceHold()
            && ! $this->dispute->policeReports->contains(fn ($p) => $p->user_id === $user->id && $p->kind === 'result')
            ? ['police_upload'] : [];

        return match ($this->status) {
            self::STATUS_PENDING_ACCEPTANCE => ['cancel'],
            self::STATUS_AWAITING_PAYMENT => $role === 'buyer' ? ['pay', 'cancel'] : ['cancel'],
            // Buyer closed the Stripe page without paying: "pay" again re-opens the same page.
            self::STATUS_PAYMENT_PENDING => $role === 'buyer' ? ['pay'] : [],
            self::STATUS_FUNDS_HELD => $role === 'seller' ? ['ship', 'cancel'] : [],
            // The buyer must record the unboxing video first; only then confirm / dispute.
            self::STATUS_SHIPPED => match (true) {
                $role !== 'buyer' => [],
                ! $this->hasUnboxingVideo() => $this->isWithinInspectionPeriod() ? ['record_unboxing'] : ['confirm'], // late: same as auto-release
                default => $this->isWithinInspectionPeriod() ? ['confirm', 'dispute'] : ['confirm'],
            },
            self::STATUS_DISPUTED => [...($role === 'seller' && $this->dispute?->seller_response === null ? ['respond'] : []), ...$answer, ...$police],
            // Refund after return: the buyer sends the item back, then the seller checks it.
            self::STATUS_RETURN_REQUESTED => $role === 'buyer' ? ['return'] : [],
            self::STATUS_RETURN_SHIPPED => $role === 'seller' ? ['confirm_return', 'return_problem'] : [],
            default => [], // final states
        };
    }
}

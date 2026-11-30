<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Deal actions: create, accept (join with code), cancel, ship.
 *
 * Split of work:
 *   DealService      -> "is THIS user allowed?" (party, not creator, payout ready, ...)
 *   DealStateMachine -> "is this status change allowed?" + transaction + timeline event
 *
 * Verified / not suspended is already checked by route middleware before we get here.
 */
class DealService
{
    private const DISK = 'local';

    /** Letters and digits that are hard to confuse when read aloud or typed (no 0/O, 1/I/L). */
    private const CODE_CHARACTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private DealStateMachine $stateMachine,
        private PaymentService $payments,
        private Notifier $notifier,
    ) {}

    /**
     * @param  'buyer'|'seller'  $role  the role the CREATOR takes
     * @param  UploadedFile[]  $photos
     */
    public function create(User $creator, string $role, array $data, array $photos = []): Deal
    {
        $this->ensureFreshLocation($creator);

        if ($role === 'seller' && ! $creator->hasPayoutReady()) {
            throw new BusinessRuleException(
                'Add your bank details before creating a deal as the seller.',
                'PAYOUT_NOT_READY',
                403,
            );
        }

        $code = $this->generateUniqueCode();

        // Save photos first (outside the DB transaction), remove them again if the DB part fails.
        $paths = array_map(fn (UploadedFile $photo) => $photo->store("deals/{$code}", self::DISK), $photos);

        try {
            return DB::transaction(function () use ($creator, $role, $data, $code, $paths) {
                $deal = $this->stateMachine->create([
                    ...$data,
                    'code' => $code,
                    'creator_id' => $creator->id,
                    // The creator fills one role; the other stays NULL until someone joins.
                    'seller_id' => $role === 'seller' ? $creator->id : null,
                    'buyer_id' => $role === 'buyer' ? $creator->id : null,
                ], $creator);

                foreach ($paths as $path) {
                    $deal->photos()->create(['path' => $path]);
                }

                return $deal;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($paths);
            throw $e;
        }
    }

    /** Both parties must have a GPS location from the last couple of hours (shown on the deal). */
    private function ensureFreshLocation(User $user): void
    {
        if (! $user->hasFreshLocation()) {
            throw new BusinessRuleException(
                'Your location must be detected by GPS before you create or join a deal. Open the app with location on and try again.',
                'LOCATION_REQUIRED',
                403,
            );
        }
    }

    /**
     * The other party joins with the code and takes the open role.
     * PENDING_ACCEPTANCE -> AWAITING_PAYMENT
     */
    public function accept(Deal $deal, User $joiner): Deal
    {
        // Friendly error first; the state machine checks again under the row lock.
        if ($deal->status !== Deal::STATUS_PENDING_ACCEPTANCE) {
            throw new BusinessRuleException('This deal is no longer open for joining.', 'DEAL_NOT_OPEN');
        }

        $this->ensureFreshLocation($joiner);

        return $this->stateMachine->transition(
            $deal,
            Deal::STATUS_AWAITING_PAYMENT,
            $joiner,
            'Joined and accepted the deal',
            function (Deal $locked) use ($joiner) {
                // These checks run on the LOCKED row, so two people cannot join at the same time.
                if ($locked->creator_id === $joiner->id) {
                    throw new BusinessRuleException('You cannot join your own deal.', 'CANNOT_JOIN_OWN_DEAL', 403);
                }

                $role = $locked->openRole();

                if ($role === null) {
                    throw new BusinessRuleException('This deal already has a buyer and a seller.', 'DEAL_NOT_OPEN');
                }

                if ($role === 'seller' && ! $joiner->hasPayoutReady()) {
                    throw new BusinessRuleException(
                        'Add your bank details before joining as the seller.',
                        'PAYOUT_NOT_READY',
                        403,
                    );
                }

                $locked->{$role.'_id'} = $joiner->id;
            },
        );
    }

    /**
     * Before payment: buyer or seller cancels.      PENDING_ACCEPTANCE / AWAITING_PAYMENT -> CANCELLED
     * After payment, before shipping: SELLER only.  FUNDS_HELD -> REFUNDED (Stripe refund to buyer)
     */
    public function cancel(Deal $deal, User $user, ?string $reason = null): Deal
    {
        if (! $deal->isParty($user)) {
            throw new BusinessRuleException('You are not part of this deal.', 'NOT_A_PARTY', 403);
        }

        if ($deal->isFinal()) {
            throw new BusinessRuleException("This deal is already closed ({$deal->status}).", 'DEAL_CLOSED');
        }

        $role = $deal->roleOf($user);
        $note = "Cancelled by {$role}".($reason ? ": {$reason}" : '');

        if (in_array($deal->status, [Deal::STATUS_PENDING_ACCEPTANCE, Deal::STATUS_AWAITING_PAYMENT], true)) {
            return $this->stateMachine->transition($deal, Deal::STATUS_CANCELLED, $user, $note);
        }

        if ($deal->status === Deal::STATUS_FUNDS_HELD && $role === 'seller') {
            return $this->payments->refundBuyer($deal, $user, $note.' (buyer refunded)');
        }

        $message = match ($deal->status) {
            Deal::STATUS_FUNDS_HELD => 'The money is held. Only the seller can cancel now (the buyer gets a full refund).',
            Deal::STATUS_PAYMENT_PENDING => 'Payment is in progress and cannot be cancelled right now.',
            default => 'This deal can no longer be cancelled. Raise a dispute if there is a problem.',
        };

        throw new BusinessRuleException($message, 'CANNOT_CANCEL');
    }

    /**
     * Seller marks the item as shipped. FUNDS_HELD -> SHIPPED
     * The buyer's inspection period (inspection_days) starts now.
     */
    public function ship(Deal $deal, User $seller, string $courier, string $trackingNumber, UploadedFile $proofPhoto, ?string $serialNumber = null): Deal
    {
        if ($deal->seller_id !== $seller->id) {
            throw new BusinessRuleException('Only the seller can mark this deal as shipped.', 'NOT_THE_SELLER', 403);
        }

        if ($deal->status !== Deal::STATUS_FUNDS_HELD) {
            throw new BusinessRuleException('You can only ship after the buyer has paid.', 'NOT_FUNDS_HELD');
        }

        $path = $proofPhoto->store("deals/{$deal->code}/shipment", self::DISK);

        try {
            return $this->stateMachine->transition(
                $deal,
                Deal::STATUS_SHIPPED,
                $seller,
                "Shipped with {$courier}, tracking {$trackingNumber}".($serialNumber ? ", serial {$serialNumber}" : ''),
                fn (Deal $locked) => $locked->shipment()->create([
                    'courier' => $courier,
                    'tracking_number' => $trackingNumber,
                    'serial_number' => $serialNumber,
                    'proof_photo_path' => $path,
                    'shipped_at' => now(),
                ]),
            );
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }
    }

    /**
     * Buyer uploads the unboxing video (recorded in the app while opening the parcel).
     * Required before the buyer can confirm or raise a dispute. Status stays SHIPPED;
     * a timeline line SHIPPED -> SHIPPED records when it was uploaded. Only once per deal.
     */
    public function uploadUnboxingVideo(Deal $deal, User $buyer, UploadedFile $video): Deal
    {
        if ($deal->buyer_id !== $buyer->id) {
            throw new BusinessRuleException('Only the buyer can upload the unboxing video.', 'NOT_THE_BUYER', 403);
        }

        if ($deal->status !== Deal::STATUS_SHIPPED) {
            throw new BusinessRuleException('The unboxing video can only be uploaded after the item is shipped.', 'NOT_SHIPPED');
        }

        if (! $deal->isWithinInspectionPeriod()) {
            throw new BusinessRuleException("The {$deal->inspection_days}-day inspection period is over.", 'INSPECTION_PERIOD_OVER');
        }

        $path = $video->store("deals/{$deal->code}/unboxing", self::DISK);

        try {
            // Through the state machine: the deal row is locked and checked AGAIN, so an upload that
            // finishes just as the deal is auto-released (or disputed) is refused instead of saved.
            $this->stateMachine->record($deal, $buyer, 'Buyer uploaded the unboxing video', function (Deal $locked) use ($path) {
                if ($locked->status !== Deal::STATUS_SHIPPED) {
                    throw new BusinessRuleException('This deal is no longer waiting for the unboxing video.', 'NOT_SHIPPED');
                }
                if (! $locked->isWithinInspectionPeriod()) {
                    throw new BusinessRuleException("The {$locked->inspection_days}-day inspection period is over.", 'INSPECTION_PERIOD_OVER');
                }

                $shipment = Shipment::where('deal_id', $locked->id)->lockForUpdate()->firstOrFail();
                if ($shipment->unboxing_video_path !== null) {
                    throw new BusinessRuleException('The unboxing video is already uploaded.', 'UNBOXING_ALREADY_UPLOADED');
                }
                $shipment->forceFill(['unboxing_video_path' => $path, 'unboxing_uploaded_at' => now()])->save();
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }

        $this->notifier->notify($deal->seller, 'Unboxing video recorded',
            "The buyer recorded the unboxing video for {$deal->title}. They can now confirm or report a problem.",
            ['deal_id' => $deal->id]);

        return $deal->fresh();
    }

    /**
     * The buyer may confirm or dispute only after uploading the unboxing video.
     * (Admin decisions and the automatic release do not need it.)
     */
    public static function ensureUnboxingVideo(Deal $deal): void
    {
        if (! $deal->hasUnboxingVideo()) {
            throw new BusinessRuleException(
                'Please record the unboxing video first (open the parcel on camera in the app).',
                'UNBOXING_VIDEO_REQUIRED',
            );
        }
    }

    private function generateUniqueCode(): string
    {
        // 31^6 = ~887 million codes, so a clash is very rare; we still check.
        // The UNIQUE index on deals.code is the final guard.
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_CHARACTERS[random_int(0, strlen(self::CODE_CHARACTERS) - 1)];
            }
        } while (Deal::where('code', $code)->exists());

        return $code;
    }
}

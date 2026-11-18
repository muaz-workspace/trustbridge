<?php

namespace App\Services;

use App\Events\DisputeResponded;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Dispute flow (DESIGN.md section 6). A dispute freezes the money until an admin decides.
 *
 *   raise    buyer, SHIPPED and within inspection_days     SHIPPED -> DISPUTED
 *   respond  seller adds their side + photos (once)        (no status change)
 *   resolve  admin: full refund or full release, with reason
 *            refund  -> DISPUTED -> REFUNDED  (Stripe refund to buyer)
 *            release -> DISPUTED -> COMPLETED (seller payout pending)
 */
class DisputeService
{
    private const DISK = 'local';

    public function __construct(
        private DealStateMachine $stateMachine,
        private PaymentService $payments,
        private ModerationService $moderation,
    ) {}

    /**
     * @param  UploadedFile[]  $photos  up to 5
     */
    public function raise(Deal $deal, User $buyer, string $reason, string $description, array $photos = []): Dispute
    {
        if ($deal->buyer_id !== $buyer->id) {
            throw new BusinessRuleException('Only the buyer can raise a dispute.', 'NOT_THE_BUYER', 403);
        }

        if ($deal->status !== Deal::STATUS_SHIPPED) {
            throw new BusinessRuleException('A dispute can only be raised after the item is shipped.', 'NOT_SHIPPED');
        }

        if (! $deal->isWithinInspectionPeriod()) {
            throw new BusinessRuleException(
                "The {$deal->inspection_days}-day inspection period is over.",
                'INSPECTION_PERIOD_OVER',
            );
        }

        $paths = $this->storePhotos($deal, $photos);

        try {
            $dispute = null;

            $this->stateMachine->transition(
                $deal,
                Deal::STATUS_DISPUTED,
                $buyer,
                'Dispute raised: '.str_replace('_', ' ', $reason),
                function (Deal $locked) use ($buyer, $reason, $description, $paths, &$dispute) {
                    $dispute = $locked->dispute()->create([
                        'raised_by' => $buyer->id,
                        'reason' => $reason,
                        'description' => $description,
                        'status' => Dispute::STATUS_OPEN,
                    ]);

                    foreach ($paths as $path) {
                        $dispute->evidence()->create(['user_id' => $buyer->id, 'path' => $path]);
                    }
                },
            );

            return $dispute;
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($paths);
            throw $e;
        }
    }

    /**
     * @param  UploadedFile[]  $photos  up to 5
     */
    public function respond(Dispute $dispute, User $seller, string $response, array $photos = []): Dispute
    {
        $deal = $dispute->deal;

        if ($deal->seller_id !== $seller->id) {
            throw new BusinessRuleException('Only the seller can respond to this dispute.', 'NOT_THE_SELLER', 403);
        }

        $paths = $this->storePhotos($deal, $photos);

        try {
            return DB::transaction(function () use ($dispute, $seller, $response, $paths) {
                $locked = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== Dispute::STATUS_OPEN) {
                    throw new BusinessRuleException('This dispute is already resolved.', 'DISPUTE_RESOLVED');
                }

                if ($locked->seller_response !== null) {
                    throw new BusinessRuleException('You have already responded to this dispute.', 'ALREADY_RESPONDED');
                }

                $locked->seller_response = $response;
                $locked->save();

                foreach ($paths as $path) {
                    $locked->evidence()->create(['user_id' => $seller->id, 'path' => $path]);
                }

                DisputeResponded::dispatch($locked);

                return $locked;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($paths);
            throw $e;
        }
    }

    /**
     * Admin decision. Everything happens in ONE transaction: if the Stripe refund fails,
     * the dispute stays open, the deal stays DISPUTED and no flag/suspend is saved.
     *
     * @param  'refund'|'release'  $decision
     * @param  ?array{target: 'buyer'|'seller', action: 'flag'|'suspend'}  $moderation
     *         optional: also flag or suspend the party who tried to cheat (same reason is logged)
     */
    public function resolve(Dispute $dispute, User $admin, string $decision, string $reason, ?array $moderation = null): Dispute
    {
        if (! $admin->can('move-money')) { // refund / release moves money: super + finance only
            throw new BusinessRuleException('Only a finance or super admin can resolve disputes.', 'NOT_ALLOWED', 403);
        }

        if (! in_array($decision, [Dispute::DECISION_REFUND, Dispute::DECISION_RELEASE], true)) {
            throw new BusinessRuleException('Decision must be refund or release.', 'INVALID_DECISION', 422);
        }

        return DB::transaction(function () use ($dispute, $admin, $decision, $reason, $moderation) {
            // Lock the dispute so two admins cannot decide it at the same time.
            $locked = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Dispute::STATUS_OPEN) {
                throw new BusinessRuleException('This dispute is already resolved.', 'DISPUTE_RESOLVED');
            }

            $note = "Admin decision ({$decision}): {$reason}";

            if ($moderation) {
                $target = $moderation['target'] === 'buyer' ? $locked->deal->buyer : $locked->deal->seller;
                $this->moderation->apply($target, $admin, $moderation['action'], "Dispute on deal {$locked->deal->code}: {$reason}", $locked);
            }

            if ($decision === Dispute::DECISION_REFUND) {
                $this->payments->refundBuyer($locked->deal, $admin, $note);
            } else {
                $this->payments->releaseToSeller($locked->deal, $admin, $note);
            }

            $locked->status = Dispute::STATUS_RESOLVED;
            $locked->decision = $decision;
            $locked->decision_reason = $reason;
            $locked->decided_by = $admin->id;
            $locked->decided_at = now();
            $locked->save();

            return $locked;
        });
    }

    /** @param UploadedFile[] $photos */
    private function storePhotos(Deal $deal, array $photos): array
    {
        return array_map(
            fn (UploadedFile $photo) => $photo->store("deals/{$deal->code}/dispute", self::DISK),
            $photos,
        );
    }
}

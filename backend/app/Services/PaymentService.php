<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Events\SellerPaidOut;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * All money-related deal actions. Every status change still goes through DealStateMachine.
 *
 *   startCheckout          AWAITING_PAYMENT -> PAYMENT_PENDING     (buyer taps Pay)
 *   markPaid               PAYMENT_PENDING  -> FUNDS_HELD          (ONLY from the verified webhook)
 *   markCheckoutExpired    PAYMENT_PENDING  -> AWAITING_PAYMENT    (webhook: expired or payment failed)
 *   releaseToSeller        SHIPPED / DISPUTED -> COMPLETED         (buyer confirms, or admin decides)
 *   refundBuyer            FUNDS_HELD / DISPUTED -> REFUNDED       (seller cancels, or admin decides)
 *   autoRelease            SHIPPED -> COMPLETED                    (system: inspection period over, no dispute)
 *   recordSellerPayout     COMPLETED: admin records the bank transfer to the seller
 */
class PaymentService
{
    public function __construct(
        private DealStateMachine $stateMachine,
        private PaymentGateway $gateway,
    ) {}

    /**
     * Buyer taps Pay. Returns the Stripe Checkout URL the app opens in a browser tab.
     * Tapping Pay again while PAYMENT_PENDING re-opens the same (still open) checkout page.
     *
     * @return array{deal: Deal, checkout_url: string}
     */
    public function startCheckout(Deal $deal, User $buyer, string $successUrl, string $cancelUrl): array
    {
        if ($deal->buyer_id !== $buyer->id) {
            throw new BusinessRuleException('Only the buyer can pay for this deal.', 'NOT_THE_BUYER', 403);
        }

        if ($deal->status === Deal::STATUS_PAYMENT_PENDING && $deal->stripe_checkout_session_id) {
            $session = $this->gateway->getCheckoutSession($deal->stripe_checkout_session_id);

            if ($session['status'] === 'open' && $session['url']) {
                return ['deal' => $deal, 'checkout_url' => $session['url']];
            }

            throw new BusinessRuleException(
                'Your previous payment is still being processed. Please refresh the deal in a moment.',
                'PAYMENT_IN_PROGRESS',
            );
        }

        if ($deal->status !== Deal::STATUS_AWAITING_PAYMENT) {
            throw new BusinessRuleException('This deal is not waiting for payment.', 'NOT_AWAITING_PAYMENT');
        }

        $checkoutUrl = null;

        $deal = $this->stateMachine->transition(
            $deal,
            Deal::STATUS_PAYMENT_PENDING,
            $buyer,
            'Checkout started',
            function (Deal $locked) use ($successUrl, $cancelUrl, &$checkoutUrl) {
                // Called under the row lock, so a double tap cannot create two checkout sessions.
                // The key changes for each new attempt (an expired session needs a new one).
                $attempt = $locked->events()->where('to_status', Deal::STATUS_PAYMENT_PENDING)->count() + 1;

                $session = $this->gateway->createCheckoutSession(
                    $locked, $successUrl, $cancelUrl, $locked->idempotencyKey("checkout-{$attempt}")
                );

                $locked->stripe_checkout_session_id = $session['id'];
                $checkoutUrl = $session['url'];
            },
        );

        return ['deal' => $deal, 'checkout_url' => $checkoutUrl];
    }

    /**
     * Webhook "checkout.session.completed". Checks everything before marking the deal paid
     * (CLAUDE.md core rule 5). Returns a short result for the webhook log.
     */
    public function markPaid(Deal $deal, string $sessionId, string $paymentStatus, int $amountTotal, string $currency, ?string $paymentIntentId): string
    {
        $problem = match (true) {
            $deal->stripe_checkout_session_id !== $sessionId => 'session id does not match the deal',
            $deal->status !== Deal::STATUS_PAYMENT_PENDING => "deal is {$deal->status}, not PAYMENT_PENDING",
            $paymentStatus !== 'paid' => "payment_status is {$paymentStatus}",
            $amountTotal !== $deal->amountInCents() => "amount {$amountTotal} does not match deal amount {$deal->amountInCents()}",
            strtolower($currency) !== config('services.stripe.currency') => "currency {$currency} is not MYR",
            $paymentIntentId === null => 'no payment intent',
            default => null,
        };

        if ($problem) {
            // Not marked as paid. Logged so an admin can investigate.
            Log::warning("Stripe checkout for deal {$deal->id} NOT accepted: {$problem}", ['session' => $sessionId]);

            return "ignored: {$problem}";
        }

        $this->stateMachine->transition(
            $deal,
            Deal::STATUS_FUNDS_HELD,
            null, // the system (Stripe webhook), not a user
            'Payment received by Stripe; funds held',
            fn (Deal $locked) => $locked->stripe_payment_intent_id = $paymentIntentId,
        );

        return 'deal marked FUNDS_HELD';
    }

    /** Webhook "checkout.session.expired" / "async_payment_failed": no money, buyer may try again. */
    public function markCheckoutExpired(Deal $deal, string $sessionId, string $note): string
    {
        if ($deal->stripe_checkout_session_id !== $sessionId || $deal->status !== Deal::STATUS_PAYMENT_PENDING) {
            return 'ignored: not the current checkout of a PAYMENT_PENDING deal';
        }

        $this->stateMachine->transition($deal, Deal::STATUS_AWAITING_PAYMENT, null, $note);

        return 'deal back to AWAITING_PAYMENT';
    }

    /**
     * Release the money to the seller: SHIPPED -> COMPLETED (buyer confirms)
     * or DISPUTED -> COMPLETED (admin decides, Step 6).
     *
     * CLAUDE.md core rule 6: the seller can NEVER trigger this. The callers check that the
     * actor is the buyer or an admin; we check again here as a last line of defence.
     *
     * The money stays in the TrustBridge Stripe balance; the deal now shows "payout pending"
     * until an admin pays the seller and calls recordSellerPayout().
     */
    public function releaseToSeller(Deal $deal, User $actor, string $note): Deal
    {
        $this->ensureNotSeller($deal, $actor);

        // The buyer may only release a SHIPPED deal. Checked on the LOCKED row: DISPUTED -> COMPLETED is a
        // legal move (admin decision), so a Confirm that arrives just after the buyer's own dispute must not
        // slip through. The buyer confirms only after the unboxing video, while it can still matter (a dispute
        // is possible); once the inspection period is over, confirming equals the automatic release.
        $buyerChecks = $deal->buyer_id === $actor->id ? function (Deal $locked) {
            if ($locked->status !== Deal::STATUS_SHIPPED) {
                throw new BusinessRuleException('You can only confirm after the seller has shipped.', 'NOT_SHIPPED');
            }
            if ($locked->isWithinInspectionPeriod()) {
                DealService::ensureUnboxingVideo($locked);
            }
        } : null;

        return $this->stateMachine->transition($deal, Deal::STATUS_COMPLETED, $actor, $note, $buyerChecks);
    }

    /**
     * The system releases the money because the buyer neither confirmed nor disputed
     * before the inspection period ended. Run by `php artisan deals:process-deadlines`.
     *
     * This is not the seller releasing (core rule 6): the seller cannot call it, and it only
     * works after the deadline. Both checks are repeated on the LOCKED row, so a dispute raised
     * at the same moment wins: the deal must still be SHIPPED (DISPUTED -> COMPLETED is a legal move
     * for an admin decision, so the state machine alone would allow it).
     */
    public function autoRelease(Deal $deal): Deal
    {
        return $this->stateMachine->transition(
            $deal,
            Deal::STATUS_COMPLETED,
            null, // system
            "Released automatically: the {$deal->inspection_days}-day inspection period ended without a dispute",
            function (Deal $locked) {
                if ($locked->status !== Deal::STATUS_SHIPPED) {
                    throw new BusinessRuleException("This deal is {$locked->status}, not SHIPPED.", 'INVALID_TRANSITION');
                }
                if ($locked->isWithinInspectionPeriod()) {
                    throw new BusinessRuleException('The inspection period has not ended yet.', 'INSPECTION_NOT_OVER');
                }
            },
        );
    }

    /**
     * "Refund after return", but the buyer did not send the item back in time: RETURN_REQUESTED -> COMPLETED.
     * Run by the system only (deals:process-deadlines), so it is not the seller releasing (core rule 6).
     * The deadline is checked again on the LOCKED row, so a return sent at the same moment wins.
     */
    public function releaseNotReturned(Deal $deal): Deal
    {
        return $this->stateMachine->transition(
            $deal,
            Deal::STATUS_COMPLETED,
            null, // system
            'Released automatically: the buyer did not send the item back within '.config('trustbridge.return_days').' days',
            function (Deal $locked) {
                $due = $locked->returnDueAt();
                if (! $due || $due->isFuture()) {
                    throw new BusinessRuleException('The buyer still has time to send the item back.', 'RETURN_NOT_OVER');
                }
            },
        );
    }

    /**
     * Full refund to the buyer's card:
     *   FUNDS_HELD     -> REFUNDED  seller cancels before shipping, or the system (dispatch deadline missed)
     *   DISPUTED       -> REFUNDED  admin decides
     *   RETURN_SHIPPED -> REFUNDED  the returned item arrived (seller confirms, or the system after the check period)
     * The deal only becomes REFUNDED if Stripe accepts the refund; otherwise everything rolls back.
     *
     * @param  ?User  $actor  null = the system (automatic refund)
     */
    public function refundBuyer(Deal $deal, ?User $actor, string $note): Deal
    {
        return $this->stateMachine->transition(
            $deal,
            Deal::STATUS_REFUNDED,
            $actor,
            $note,
            function (Deal $locked) {
                if (! $locked->stripe_payment_intent_id) {
                    throw new BusinessRuleException('No payment found to refund.', 'NO_PAYMENT');
                }

                // Idempotency key based on the deal id (core rule 7): if this request is retried,
                // Stripe returns the SAME refund instead of refunding twice.
                $refund = $this->gateway->refund(
                    $locked->stripe_payment_intent_id,
                    $locked->amountInCents(),
                    $locked->idempotencyKey('refund'),
                );

                if (! in_array($refund['status'], ['succeeded', 'pending'], true)) {
                    throw new BusinessRuleException("Stripe refund {$refund['status']}.", 'REFUND_FAILED', 502);
                }

                $locked->stripe_refund_id = $refund['id'];
            },
        );
    }

    /** Admin has sent the money to the seller's bank account and records the reference. */
    public function recordSellerPayout(Deal $deal, User $admin, string $reference): Deal
    {
        if (! $admin->can('move-money')) {
            throw new BusinessRuleException('Only an admin or finance staff can record seller payouts.', 'NOT_ALLOWED', 403);
        }

        $updated = Deal::whereKey($deal->id)
            ->where('status', Deal::STATUS_COMPLETED)
            ->whereNull('seller_paid_at')
            ->update([
                'seller_paid_at' => now(),
                'seller_payout_reference' => $reference,
                'seller_paid_by' => $admin->id,
            ]);

        // 0 rows = not COMPLETED, or already recorded (e.g. two admins at once).
        if ($updated === 0) {
            throw new BusinessRuleException('This deal is not waiting for a seller payout.', 'PAYOUT_NOT_PENDING');
        }

        $deal = $deal->fresh();
        SellerPaidOut::dispatch($deal);

        return $deal;
    }

    private function ensureNotSeller(Deal $deal, User $actor): void
    {
        $isBuyer = $actor->id === $deal->buyer_id;

        if (! $isBuyer && ! $actor->can('move-money')) {
            throw new BusinessRuleException(
                'Only the buyer or an admin can release the money.',
                'RELEASE_NOT_ALLOWED',
                403,
            );
        }
    }
}

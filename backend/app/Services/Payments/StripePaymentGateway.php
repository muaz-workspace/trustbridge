<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Stripe (test mode) implementation of PaymentGateway.
 *
 * Money flow: the buyer pays into the TrustBridge platform account with Stripe Checkout.
 * Stripe holds it there. We either refund it (Stripe Refund) or, on release, the admin pays
 * the seller by bank transfer (see PaymentService::recordSellerPayout).
 *
 * We never see or store card numbers: the buyer types them on Stripe's own page.
 */
class StripePaymentGateway implements PaymentGateway
{
    public function __construct(private StripeClient $stripe) {}

    public function createCheckoutSession(Deal $deal, string $successUrl, string $cancelUrl, string $idempotencyKey): array
    {
        $session = $this->call(fn () => $this->stripe->checkout->sessions->create([
            'mode' => 'payment',
            // Which payment methods appear (cards, FPX, ...) is set in the Stripe Dashboard:
            // Settings > Payment methods. Stripe no longer accepts a list here.
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => config('services.stripe.currency'),
                    'unit_amount' => $deal->amountInCents(),
                    'product_data' => [
                        'name' => $deal->title,
                        'description' => "TrustBridge escrow deal {$deal->code}",
                    ],
                ],
            ]],
            // deal_id lets the webhook find the deal again
            'client_reference_id' => (string) $deal->id,
            'metadata' => ['deal_id' => (string) $deal->id, 'deal_code' => $deal->code],
            'payment_intent_data' => [
                'metadata' => ['deal_id' => (string) $deal->id, 'deal_code' => $deal->code],
            ],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            // Unpaid sessions expire after 1 hour; the webhook then puts the deal back to AWAITING_PAYMENT.
            'expires_at' => now()->addHour()->timestamp,
        ], ['idempotency_key' => $idempotencyKey]));

        return ['id' => $session->id, 'url' => $session->url];
    }

    public function getCheckoutSession(string $sessionId): array
    {
        $session = $this->call(fn () => $this->stripe->checkout->sessions->retrieve($sessionId));

        return ['status' => $session->status, 'url' => $session->url];
    }

    public function refund(string $paymentIntentId, int $amountInCents, string $idempotencyKey): array
    {
        $refund = $this->call(fn () => $this->stripe->refunds->create([
            'payment_intent' => $paymentIntentId,
            'amount' => $amountInCents,
            'reason' => 'requested_by_customer',
        ], ['idempotency_key' => $idempotencyKey]));

        return ['id' => $refund->id, 'status' => $refund->status];
    }

    /** Turn Stripe errors into one clean API error for the app (HTTP 502). */
    private function call(callable $request): mixed
    {
        try {
            return $request();
        } catch (ApiErrorException $e) {
            report($e); // full details go to storage/logs/laravel.log

            throw new BusinessRuleException(
                'The payment provider could not complete this request. Please try again.',
                'PAYMENT_PROVIDER_ERROR',
                502,
            );
        }
    }
}

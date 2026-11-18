<?php

namespace App\Contracts;

use App\Models\Deal;

/**
 * Everything TrustBridge asks a payment provider to do.
 *
 * The app only talks to this interface, never to Stripe directly, so:
 *  - tests use a fake gateway (no network calls), and
 *  - another provider (e.g. Razorpay Curlec) could be added later behind the same methods.
 *
 * Bound to StripePaymentGateway in AppServiceProvider.
 */
interface PaymentGateway
{
    /**
     * Create a hosted checkout page for the buyer.
     *
     * @return array{id: string, url: string}
     */
    public function createCheckoutSession(Deal $deal, string $successUrl, string $cancelUrl, string $idempotencyKey): array;

    /**
     * @return array{status: string, url: ?string} status: open / complete / expired
     */
    public function getCheckoutSession(string $sessionId): array;

    /**
     * Refund the full amount of a payment back to the buyer's card.
     *
     * @return array{id: string, status: string} status: succeeded / pending / failed / canceled
     */
    public function refund(string $paymentIntentId, int $amountInCents, string $idempotencyKey): array;
}

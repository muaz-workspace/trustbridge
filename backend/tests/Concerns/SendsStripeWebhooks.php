<?php

namespace Tests\Concerns;

use App\Models\Deal;
use Illuminate\Testing\TestResponse;

/**
 * Sends webhooks signed exactly like Stripe does (HMAC-SHA256 of "timestamp.payload"),
 * using the test secret from phpunit.xml.
 */
trait SendsStripeWebhooks
{
    protected function stripeEvent(Deal $deal, string $type = 'checkout.session.completed', array $session = [], ?string $eventId = null): string
    {
        return json_encode([
            'id' => $eventId ?? 'evt_'.uniqid(),
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => array_merge([
                'id' => $deal->stripe_checkout_session_id,
                'object' => 'checkout.session',
                'payment_status' => 'paid',
                'amount_total' => $deal->amountInCents(),
                'currency' => 'myr',
                'payment_intent' => 'pi_test_'.$deal->id,
                'client_reference_id' => (string) $deal->id,
                'metadata' => ['deal_id' => (string) $deal->id],
            ], $session)],
        ]);
    }

    protected function sendStripeWebhook(string $payload, string $secret = 'whsec_test_secret'): TestResponse
    {
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return $this->call('POST', '/api/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }
}

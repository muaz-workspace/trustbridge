<?php

namespace Tests\Feature;

use App\Models\Deal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SendsStripeWebhooks;
use Tests\TestCase;

/**
 * The webhook is the ONLY way a deal becomes FUNDS_HELD (core rule 5).
 * Payloads are signed exactly like Stripe does (see Tests\Concerns\SendsStripeWebhooks).
 */
class StripeWebhookTest extends TestCase
{
    use RefreshDatabase, SendsStripeWebhooks;

    private Deal $deal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->deal = Deal::factory()->withBuyer(Deal::STATUS_PAYMENT_PENDING)->create([
            'price' => 4500.00,
            'stripe_checkout_session_id' => 'cs_test_abc',
        ]);
    }

    /** Event for $this->deal (session cs_test_abc, RM4500.00). */
    private function event(string $type = 'checkout.session.completed', array $session = [], string $id = 'evt_1'): string
    {
        return $this->stripeEvent($this->deal, $type, $session, $id);
    }

    private function send(string $payload, string $secret = 'whsec_test_secret')
    {
        return $this->sendStripeWebhook($payload, $secret);
    }

    public function test_paid_checkout_marks_deal_funds_held(): void
    {
        $this->send($this->event())->assertOk()->assertJsonPath('status', 'deal marked FUNDS_HELD');

        $deal = $this->deal->fresh();
        $this->assertSame('FUNDS_HELD', $deal->status);
        $this->assertSame("pi_test_{$deal->id}", $deal->stripe_payment_intent_id);
        $this->assertNotNull($deal->paid_at);
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'actor_id' => null, 'from_status' => 'PAYMENT_PENDING', 'to_status' => 'FUNDS_HELD',
        ]);
        $this->assertDatabaseHas('stripe_events', ['stripe_event_id' => 'evt_1', 'type' => 'checkout.session.completed']);
    }

    public function test_bad_signature_is_rejected(): void
    {
        $this->send($this->event(), 'whsec_attacker')->assertStatus(400);

        $this->assertSame('PAYMENT_PENDING', $this->deal->fresh()->status);
        $this->assertDatabaseCount('stripe_events', 0);
    }

    public function test_missing_signature_is_rejected(): void
    {
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $this->event())
            ->assertStatus(400);

        $this->assertSame('PAYMENT_PENDING', $this->deal->fresh()->status);
    }

    public function test_duplicate_webhook_is_ignored(): void
    {
        $this->send($this->event())->assertOk();
        $eventsAfterFirst = $this->deal->events()->count();

        $this->send($this->event())->assertOk()->assertJsonPath('status', 'duplicate, already processed');

        $this->assertDatabaseCount('stripe_events', 1);
        $this->assertSame($eventsAfterFirst, $this->deal->events()->count()); // nothing applied twice
    }

    public function test_wrong_amount_is_not_accepted(): void
    {
        $this->send($this->event(session: ['amount_total' => 100]))->assertOk();

        $this->assertSame('PAYMENT_PENDING', $this->deal->fresh()->status);
    }

    public function test_other_checkout_session_is_not_accepted(): void
    {
        $this->send($this->event(session: ['id' => 'cs_test_someone_else']))->assertOk();

        $this->assertSame('PAYMENT_PENDING', $this->deal->fresh()->status);
    }

    public function test_unpaid_session_is_not_accepted(): void
    {
        $this->send($this->event(session: ['payment_status' => 'unpaid']))->assertOk();

        $this->assertSame('PAYMENT_PENDING', $this->deal->fresh()->status);
    }

    public function test_expired_checkout_returns_deal_to_awaiting_payment(): void
    {
        $this->send($this->event('checkout.session.expired', ['payment_status' => 'unpaid']))->assertOk();

        $this->assertSame('AWAITING_PAYMENT', $this->deal->fresh()->status);
    }

    public function test_delayed_payment_success_marks_funds_held(): void
    {
        // e.g. a bank payment: "completed" arrives unpaid first, then async success.
        $this->send($this->event(session: ['payment_status' => 'unpaid'], id: 'evt_a'))->assertOk();
        $this->assertSame('PAYMENT_PENDING', $this->deal->fresh()->status);

        $this->send($this->event('checkout.session.async_payment_succeeded', id: 'evt_b'))->assertOk();
        $this->assertSame('FUNDS_HELD', $this->deal->fresh()->status);
    }

    public function test_delayed_payment_failure_returns_deal_to_awaiting_payment(): void
    {
        $this->send($this->event('checkout.session.async_payment_failed', ['payment_status' => 'unpaid']))->assertOk();

        $this->assertSame('AWAITING_PAYMENT', $this->deal->fresh()->status);
        $this->assertDatabaseHas('transaction_events', ['deal_id' => $this->deal->id, 'note' => 'Payment failed']);
    }

    public function test_unrelated_event_types_are_recorded_but_ignored(): void
    {
        $this->send($this->event('payment_intent.created'))->assertOk();

        $this->assertSame('PAYMENT_PENDING', $this->deal->fresh()->status);
        $this->assertDatabaseHas('stripe_events', ['type' => 'payment_intent.created']);
    }
}

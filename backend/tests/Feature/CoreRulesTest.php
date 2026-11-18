<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Models\Deal;
use App\Models\StripeEvent;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SendsStripeWebhooks;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/**
 * Extra checks for the CLAUDE.md core rules that other test files did not cover yet.
 * (docs/TESTING.md maps every rule to all of its tests.)
 */
class CoreRulesTest extends TestCase
{
    use RefreshDatabase, SendsStripeWebhooks;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    // Rule 2: verified and not suspended to create, join or pay

    public function test_rule2_suspended_user_cannot_join_a_deal(): void
    {
        $deal = Deal::factory()->create();
        Sanctum::actingAs(User::factory()->verified()->suspended()->create());

        $this->postJson("/api/deals/{$deal->id}/accept")->assertForbidden()->assertJsonPath('error_code', 'ACCOUNT_SUSPENDED');
        $this->assertNull($deal->fresh()->buyer_id);
    }

    public function test_rule2_suspended_user_cannot_preview_by_code(): void
    {
        $deal = Deal::factory()->create();
        Sanctum::actingAs(User::factory()->verified()->suspended()->create());

        $this->getJson("/api/deals/code/{$deal->code}")->assertForbidden();
    }

    public function test_rule2_unverified_buyer_cannot_pay(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        $deal->buyer->forceFill(['verification_status' => 'pending'])->save(); // e.g. re-verification
        Sanctum::actingAs($deal->buyer->fresh());

        $this->postJson("/api/deals/{$deal->id}/pay")->assertForbidden()->assertJsonPath('error_code', 'NOT_VERIFIED');
        $this->assertCount(0, $this->gateway->checkoutCalls);
    }

    // Rule 6: the seller can never trigger a release

    public function test_rule6_seller_cannot_release_while_disputed(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create(['shipped_at' => now()]);
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/deals/{$deal->id}/confirm")->assertForbidden();
        $this->assertSame('DISPUTED', $deal->fresh()->status);
    }

    public function test_rule6_seller_cannot_fake_a_release_with_an_unsigned_webhook(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_PAYMENT_PENDING)->create(['stripe_checkout_session_id' => 'cs_x']);

        $this->sendStripeWebhook($this->stripeEvent($deal), 'whsec_guessed_by_seller')->assertStatus(400);
        $this->assertSame('PAYMENT_PENDING', $deal->fresh()->status);
    }

    // Rule 5: duplicate webhook ignored, also at database level

    public function test_rule5_database_refuses_the_same_stripe_event_twice(): void
    {
        // If two copies of an event arrive at the same moment, both may pass the "already processed?"
        // check. The UNIQUE index then makes the second insert fail, so its transaction rolls back.
        StripeEvent::create(['stripe_event_id' => 'evt_same', 'type' => 'checkout.session.completed', 'processed_at' => now()]);

        $this->expectException(UniqueConstraintViolationException::class);
        StripeEvent::create(['stripe_event_id' => 'evt_same', 'type' => 'checkout.session.completed', 'processed_at' => now()]);
    }

    public function test_rule5_one_payment_applied_once_even_if_stripe_sends_it_three_times(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_PAYMENT_PENDING)->create(['stripe_checkout_session_id' => 'cs_x']);
        $payload = $this->stripeEvent($deal, eventId: 'evt_retry');

        foreach (range(1, 3) as $attempt) {
            $this->sendStripeWebhook($payload)->assertOk();
        }

        $this->assertSame('FUNDS_HELD', $deal->fresh()->status);
        $this->assertSame(1, $deal->events()->where('to_status', 'FUNDS_HELD')->count());
        $this->assertDatabaseCount('stripe_events', 1);
    }

    // Rule 7: idempotency keys

    public function test_rule7_retrying_a_failed_refund_uses_the_same_key(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['stripe_payment_intent_id' => 'pi_1']);
        Sanctum::actingAs($deal->seller);

        // 1st try: network error after Stripe may already have refunded
        $this->gateway->failNextCall = true;
        $this->postJson("/api/deals/{$deal->id}/cancel")->assertStatus(502);
        $this->assertSame('FUNDS_HELD', $deal->fresh()->status);

        // 2nd try sends the SAME key, so Stripe would return the first refund instead of paying twice
        $this->postJson("/api/deals/{$deal->id}/cancel")->assertOk();
        $this->assertCount(1, $this->gateway->refundCalls);
        $this->assertSame($deal->idempotencyKey('refund'), $this->gateway->refundCalls[0]['idempotencyKey']);
        $this->assertSame("deal-{$deal->id}-{$deal->code}-refund", $deal->idempotencyKey('refund'));
    }

    // Rule 8: never store card data

    public function test_rule8_no_table_has_card_data_columns(): void
    {
        $forbidden = ['card', 'pan', 'cvc', 'cvv', 'expiry', 'exp_month', 'exp_year'];

        foreach (Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;

            foreach (Schema::getColumnListing($table) as $column) {
                foreach ($forbidden as $word) {
                    $this->assertFalse(
                        $column === $word || str_starts_with($column, "{$word}_") || str_ends_with($column, "_{$word}"),
                        "Column {$table}.{$column} looks like card data."
                    );
                }
            }
        }
    }

    public function test_rule8_deal_json_never_contains_stripe_or_bank_secrets(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['stripe_payment_intent_id' => 'pi_secret_1']);
        Sanctum::actingAs($deal->buyer);

        $json = $this->getJson("/api/deals/{$deal->id}")->assertOk()->getContent();

        $this->assertStringNotContainsString('pi_secret_1', $json);
        $this->assertStringNotContainsString('112233445566', $json); // seller's bank account number
        $this->assertStringNotContainsString('payout_account', $json);
    }
}

<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/**
 * Pay, confirm (release), seller cancel after payment (refund), payout details,
 * and the admin recording the seller payout.
 */
class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    // ---------- Pay ----------

    public function test_buyer_starts_checkout(): void
    {
        $deal = Deal::factory()->withBuyer()->create(['price' => 4500.50]);
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/pay")
            ->assertOk()
            ->assertJsonPath('checkout_url', 'https://checkout.stripe.test/cs_test_1')
            ->assertJsonPath('deal.status', 'PAYMENT_PENDING')
            ->assertJsonPath('deal.available_actions', ['pay']);

        $this->assertSame('cs_test_1', $deal->fresh()->stripe_checkout_session_id);
        $this->assertSame(450050, $this->gateway->checkoutCalls[0]['amount']); // RM4500.50 in sen
        $this->assertSame("deal-{$deal->id}-{$deal->code}-checkout-1", $this->gateway->checkoutCalls[0]['idempotencyKey']);
        $this->assertStringContainsString("/payment/{$deal->id}/success", $this->gateway->checkoutCalls[0]['successUrl']);
    }

    public function test_paying_again_reopens_the_same_open_checkout(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/pay")->assertOk();
        $this->postJson("/api/deals/{$deal->id}/pay")
            ->assertOk()
            ->assertJsonPath('checkout_url', 'https://checkout.stripe.test/cs_test_1');

        $this->assertCount(1, $this->gateway->checkoutCalls); // no second session created
    }

    public function test_seller_cannot_pay(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/deals/{$deal->id}/pay")->assertForbidden()->assertJsonPath('error_code', 'NOT_THE_BUYER');
        $this->assertSame('AWAITING_PAYMENT', $deal->fresh()->status);
    }

    public function test_cannot_pay_before_both_parties_joined(): void
    {
        $buyer = User::factory()->verified()->create();
        $deal = Deal::factory()->create(['creator_id' => $buyer->id, 'seller_id' => null, 'buyer_id' => $buyer->id]);
        Sanctum::actingAs($buyer);

        $this->postJson("/api/deals/{$deal->id}/pay")->assertStatus(409)->assertJsonPath('error_code', 'NOT_AWAITING_PAYMENT');
        $this->assertCount(0, $this->gateway->checkoutCalls);
    }

    public function test_suspended_buyer_cannot_pay(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        $deal->buyer->forceFill(['account_status' => 'suspended'])->save();
        Sanctum::actingAs($deal->buyer->fresh());

        $this->postJson("/api/deals/{$deal->id}/pay")->assertForbidden()->assertJsonPath('error_code', 'ACCOUNT_SUSPENDED');
    }

    public function test_stripe_error_leaves_deal_unchanged(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        $this->gateway->failNextCall = true;
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/pay")->assertStatus(502)->assertJsonPath('error_code', 'PAYMENT_PROVIDER_ERROR');

        $this->assertSame('AWAITING_PAYMENT', $deal->fresh()->status);
        $this->assertDatabaseCount('transaction_events', 0);
    }

    public function test_return_page_never_changes_the_deal(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_PAYMENT_PENDING)->create(['stripe_checkout_session_id' => 'cs_x']);

        $this->get("/payment/{$deal->id}/success")->assertOk()->assertSee("trustbridge://deals/{$deal->id}");

        $this->assertSame('PAYMENT_PENDING', $deal->fresh()->status); // only the webhook can mark it paid
    }

    // ---------- Confirm = release ----------

    public function test_buyer_confirms_and_deal_completes_with_payout_pending(): void
    {
        $deal = $this->giveUnboxingVideo(Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()]));
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.seller_payout.status', 'pending');

        $this->assertNotNull($deal->fresh()->completed_at);
        $this->assertTrue($deal->fresh()->isSellerPayoutPending());
    }

    public function test_seller_can_never_release(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()]);
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/deals/{$deal->id}/confirm")->assertForbidden();
        $this->assertSame('SHIPPED', $deal->fresh()->status);

        // Even calling the service directly (e.g. a future bug in a controller) is refused.
        $this->expectExceptionMessage('Only the buyer or an admin can release the money.');
        app(PaymentService::class)->releaseToSeller($deal, $deal->seller, 'sneaky');
    }

    /**
     * Race: the buyer's Confirm read the deal as SHIPPED, but their own dispute committed first.
     * DISPUTED -> COMPLETED is legal for an admin, so the buyer check must run on the LOCKED row.
     */
    public function test_buyer_confirm_racing_their_own_dispute_does_not_release(): void
    {
        $deal = $this->giveUnboxingVideo(Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()]));
        $stale = Deal::find($deal->id); // what the confirm request loaded
        Deal::whereKey($deal->id)->update(['status' => Deal::STATUS_DISPUTED]); // the dispute won the race

        try {
            app(PaymentService::class)->releaseToSeller($stale, $deal->buyer, 'Buyer confirmed item received and OK');
            $this->fail('A buyer must not release a disputed deal.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('NOT_SHIPPED', $e->errorCode);
        }

        $this->assertSame('DISPUTED', $deal->fresh()->status);
        $this->assertDatabaseMissing('transaction_events', ['deal_id' => $deal->id, 'to_status' => 'COMPLETED']);
    }

    public function test_cannot_confirm_before_shipping(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/confirm")->assertStatus(409)->assertJsonPath('error_code', 'NOT_SHIPPED');
    }

    // ---------- Seller cancels after payment = refund ----------

    public function test_seller_cancels_after_payment_and_buyer_is_refunded(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create([
            'price' => 1200, 'stripe_payment_intent_id' => 'pi_test_123',
        ]);
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/deals/{$deal->id}/cancel", ['reason' => 'Item damaged before shipping'])
            ->assertOk()
            ->assertJsonPath('data.status', 'REFUNDED');

        $this->assertSame('re_test_1', $deal->fresh()->stripe_refund_id);
        $this->assertSame(['paymentIntentId' => 'pi_test_123', 'amountInCents' => 120000,
            'idempotencyKey' => "deal-{$deal->id}-{$deal->code}-refund"], $this->gateway->refundCalls[0]);
    }

    public function test_buyer_cannot_cancel_after_payment(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['stripe_payment_intent_id' => 'pi_1']);
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/cancel")->assertStatus(409)->assertJsonPath('error_code', 'CANNOT_CANCEL');
        $this->assertCount(0, $this->gateway->refundCalls);
    }

    public function test_failed_refund_keeps_funds_held(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['stripe_payment_intent_id' => 'pi_1']);
        $this->gateway->refundStatus = 'failed';
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/deals/{$deal->id}/cancel")->assertStatus(502)->assertJsonPath('error_code', 'REFUND_FAILED');

        $this->assertSame('FUNDS_HELD', $deal->fresh()->status);
        $this->assertNull($deal->fresh()->stripe_refund_id);
    }

    // ---------- Seller payout ----------

    public function test_seller_saves_bank_details_encrypted(): void
    {
        $user = User::factory()->verified()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/payout')->assertOk()->assertJsonPath('payout_ready', false);

        $this->putJson('/api/payout', [
            'bank_name' => 'CIMB', 'account_holder' => 'Ali Bin Abu', 'account_number' => '8001234567',
        ])->assertOk()
            ->assertJsonPath('payout_ready', true)
            ->assertJsonPath('account_number', '******4567');

        $raw = \DB::table('users')->where('id', $user->id)->value('payout_account_number');
        $this->assertNotSame('8001234567', $raw);                        // not plain text in the DB
        $this->assertSame('8001234567', $user->fresh()->payout_account_number); // model decrypts it
    }

    public function test_bank_details_validation(): void
    {
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->putJson('/api/payout', ['bank_name' => '', 'account_holder' => 'x', 'account_number' => '12-34'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bank_name', 'account_number']);
    }

    public function test_admin_records_seller_payout_once(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $admin = User::factory()->admin()->create();
        $service = app(PaymentService::class);

        $service->recordSellerPayout($deal, $admin, 'MBB-TRX-778899');

        $fresh = $deal->fresh();
        $this->assertNotNull($fresh->seller_paid_at);
        $this->assertSame('MBB-TRX-778899', $fresh->seller_payout_reference);
        $this->assertSame($admin->id, $fresh->seller_paid_by);
        $this->assertFalse($fresh->isSellerPayoutPending());

        $this->expectExceptionMessage('This deal is not waiting for a seller payout.');
        $service->recordSellerPayout($deal, $admin, 'again');
    }

    public function test_only_admin_records_payout_and_only_for_completed_deals(): void
    {
        $service = app(PaymentService::class);
        $completed = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $shipped = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create();

        try {
            $service->recordSellerPayout($completed, $completed->seller, 'self-paid');
            $this->fail('Seller must not record their own payout.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('NOT_ALLOWED', $e->errorCode);
        }

        $this->expectExceptionMessage('This deal is not waiting for a seller payout.');
        $service->recordSellerPayout($shipped, User::factory()->admin()->create(), 'too early');
    }
}

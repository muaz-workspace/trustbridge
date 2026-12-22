<?php

namespace Tests\Feature\WebApp;

use App\Contracts\PaymentGateway;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SendsStripeWebhooks;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/**
 * A whole deal done in the browser: create, join, pay, (webhook), ship, unboxing video, confirm.
 * Plus the core rules on the web: guards, password before money actions, the seller cannot release,
 * the Stripe return page does not mark paid, and nobody opens someone else's deal.
 */
class WebDealFlowTest extends TestCase
{
    use RefreshDatabase, SendsStripeWebhooks;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    public function test_full_deal_in_the_browser(): void
    {
        $seller = User::factory()->verified()->withPayout()->create();
        $buyer = User::factory()->verified()->create();

        // Seller creates
        $this->actingAs($seller)->post('/app/deals', [
            'role' => 'seller', 'title' => 'Fujifilm X100V', 'category' => 'camera', 'item_condition' => 'like_new',
            'price' => '5200.00', 'inspection_days' => 3,
        ])->assertRedirect();
        $deal = Deal::where('title', 'Fujifilm X100V')->firstOrFail();
        $this->assertSame(Deal::STATUS_PENDING_ACCEPTANCE, $deal->status);

        // Buyer finds it by code and joins
        $this->actingAs($buyer)->get('/app/join?code='.strtolower($deal->code))->assertRedirect("/app/join/{$deal->code}");
        $this->get("/app/join/{$deal->code}")->assertOk()->assertSee('Join as the buyer');
        $this->post("/app/deals/{$deal->id}/accept")->assertRedirect("/app/deals/{$deal->id}");
        $this->assertSame(Deal::STATUS_AWAITING_PAYMENT, $deal->fresh()->status);

        // Pay: password first, then off to Stripe Checkout
        $this->post("/app/deals/{$deal->id}/pay", ['password' => 'password'])->assertRedirect('https://checkout.stripe.test/'.$deal->fresh()->stripe_checkout_session_id);
        $this->assertSame(Deal::STATUS_PAYMENT_PENDING, $deal->fresh()->status);

        // Coming back from Stripe changes nothing (core rule 5)
        $this->get("/app/deals/{$deal->id}?payment=returned")->assertOk()->assertSee('Waiting for Stripe to confirm');
        $this->assertSame(Deal::STATUS_PAYMENT_PENDING, $deal->fresh()->status);

        // Only the signed webhook marks it paid
        $this->sendStripeWebhook($this->stripeEvent($deal->fresh()))->assertOk();
        $this->assertSame(Deal::STATUS_FUNDS_HELD, $deal->fresh()->status);

        // Seller ships
        $this->actingAs($seller)->post("/app/deals/{$deal->id}/ship", [
            'courier' => 'J&T', 'tracking_number' => 'JT123456789', 'proof_photo' => UploadedFile::fake()->image('parcel.jpg'),
        ])->assertRedirect("/app/deals/{$deal->id}");
        $this->assertSame(Deal::STATUS_SHIPPED, $deal->fresh()->status);

        // Buyer records the unboxing video in the browser (webm) and confirms with the password
        $this->actingAs($buyer)->post("/app/deals/{$deal->id}/unboxing", [
            'video' => UploadedFile::fake()->create('unboxing.webm', 2048, 'video/webm'),
        ])->assertRedirect("/app/deals/{$deal->id}")->assertSessionHasNoErrors();
        $this->assertTrue($deal->fresh()->hasUnboxingVideo());

        $this->post("/app/deals/{$deal->id}/confirm", ['password' => 'password'])->assertRedirect("/app/deals/{$deal->id}");
        $deal->refresh();
        $this->assertSame(Deal::STATUS_COMPLETED, $deal->status);
        $this->assertTrue($deal->isSellerPayoutPending());

        $this->get("/app/deals/{$deal->id}")->assertOk()->assertSee('Rate the seller');
    }

    public function test_pay_needs_the_password(): void
    {
        $deal = Deal::factory()->withBuyer()->create();

        $this->actingAs($deal->buyer)->from("/app/deals/{$deal->id}")->post("/app/deals/{$deal->id}/pay", ['password' => 'wrong'])
            ->assertRedirect("/app/deals/{$deal->id}")->assertSessionHasErrors('password');
        $this->assertCount(0, $this->gateway->checkoutCalls);
        $this->assertSame(Deal::STATUS_AWAITING_PAYMENT, $deal->fresh()->status);
    }

    public function test_seller_cannot_release_on_the_web(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()]);

        $this->actingAs($deal->seller)->from("/app/deals/{$deal->id}")->post("/app/deals/{$deal->id}/confirm", ['password' => 'password'])
            ->assertRedirect("/app/deals/{$deal->id}")->assertSessionHas('error', 'Only the buyer can confirm receipt.');
        $this->assertSame(Deal::STATUS_SHIPPED, $deal->fresh()->status);
    }

    public function test_dispute_without_the_unboxing_video_is_refused(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()]);
        $deal->shipment()->create(['courier' => 'J&T', 'tracking_number' => 'JT1', 'shipped_at' => now()]);

        $this->actingAs($deal->buyer)->from("/app/deals/{$deal->id}")->post("/app/deals/{$deal->id}/dispute", [
            'reason' => 'damaged', 'description' => 'Screen is cracked.',
        ])->assertSessionHas('error');
        $this->assertSame(Deal::STATUS_SHIPPED, $deal->fresh()->status);
    }

    public function test_deal_list_shows_only_my_deals(): void
    {
        $mine = Deal::factory()->withBuyer()->create(['title' => 'Mine X100V']);
        Deal::factory()->withBuyer()->create(['title' => 'Someone else Leica']);

        $this->actingAs($mine->buyer)->get('/app/deals')->assertOk()->assertSee('Mine X100V')->assertDontSee('Someone else Leica');
        $this->get('/app/deals?role=seller')->assertOk()->assertDontSee('Mine X100V');
    }

    public function test_nobody_opens_someone_elses_deal(): void
    {
        $deal = Deal::factory()->withBuyer()->create();

        $this->actingAs(User::factory()->verified()->create())->get("/app/deals/{$deal->id}")->assertForbidden();
    }

    public function test_unverified_user_cannot_create_or_join(): void
    {
        $deal = Deal::factory()->create();
        $user = User::factory()->create(); // unverified

        $this->actingAs($user)->get('/app/deals/new')->assertRedirect('/app');
        $this->post("/app/deals/{$deal->id}/accept")->assertRedirect('/app');
        $this->assertNull($deal->fresh()->buyer_id);
    }

    public function test_suspended_user_cannot_pay(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        $deal->buyer->forceFill(['account_status' => User::ACCOUNT_SUSPENDED])->save();

        $this->actingAs($deal->buyer->fresh())->post("/app/deals/{$deal->id}/pay", ['password' => 'password'])->assertRedirect('/app');
        $this->assertCount(0, $this->gateway->checkoutCalls);
    }

    public function test_old_location_blocks_joining(): void
    {
        $deal = Deal::factory()->create();
        $buyer = User::factory()->verified()->create(['location_updated_at' => now()->subDays(2)]);

        $this->actingAs($buyer)->from("/app/join/{$deal->code}")->post("/app/deals/{$deal->id}/accept")->assertSessionHas('error');
        $this->assertNull($deal->fresh()->buyer_id);
    }

    public function test_bank_account_needs_the_password_and_is_stored_encrypted(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)->put('/app/payout', [
            'bank_name' => 'CIMB', 'account_holder' => 'Ali', 'account_number' => '7012345678', 'password' => 'wrong',
        ])->assertSessionHasErrors('password');
        $this->assertFalse($user->fresh()->hasPayoutReady());

        $this->put('/app/payout', [
            'bank_name' => 'CIMB', 'account_holder' => 'Ali', 'account_number' => '7012345678', 'password' => 'password',
        ])->assertRedirect('/app/payout');
        $this->assertTrue($user->fresh()->hasPayoutReady());
        $this->get('/app/payout')->assertSee('******5678')->assertDontSee('7012345678');
    }

    public function test_chat_message_from_the_web(): void
    {
        $deal = Deal::factory()->withBuyer()->create();

        $this->actingAs($deal->buyer)->post("/app/deals/{$deal->id}/chat", ['body' => 'Is the box included?'])->assertRedirect();
        $this->get("/app/deals/{$deal->id}/chat")->assertOk()->assertSee('Is the box included?');
        $this->actingAs(User::factory()->verified()->create())->get("/app/deals/{$deal->id}/chat")->assertForbidden();
    }
}

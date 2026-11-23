<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Filament\Resources\Deals\Pages\ViewDeal;
use App\Filament\Resources\Disputes\Pages\ViewDispute;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Concerns\SendsStripeWebhooks;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/**
 * Whole deals from start to finish, through the same doors the real users use:
 * the API (as the app), signed Stripe webhooks (as Stripe), and Filament pages (as the admin).
 * Only Stripe itself is replaced by FakePaymentGateway.
 *
 * Each journey ends by checking the full timeline, so it also proves core rule 4:
 * every status change writes exactly one transaction_events row, with the right actor.
 */
class EndToEndTest extends TestCase
{
    use RefreshDatabase, SendsStripeWebhooks;

    private FakePaymentGateway $gateway;

    private User $ali;   // seller

    private User $siti;  // buyer

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->ali = User::factory()->verified()->withPayout()->create(['name' => 'Ali']);
        $this->siti = User::factory()->verified()->create(['name' => 'Siti']);
        $this->admin = User::factory()->admin()->create(['name' => 'Admin']);
    }

    /** Ali creates, Siti joins and pays, Stripe confirms. Returns the deal in FUNDS_HELD. */
    private function dealWithFundsHeld(): Deal
    {
        Sanctum::actingAs($this->ali);
        $id = $this->post('/api/deals', [
            'role' => 'seller', 'title' => 'Sony A7 III', 'category' => 'camera', 'item_condition' => 'good',
            'price' => '4500.00', 'inspection_days' => 3, 'photos' => [UploadedFile::fake()->image('a.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $code = Deal::find($id)->code;

        Sanctum::actingAs($this->siti);
        $this->getJson("/api/deals/code/{$code}")->assertOk()->assertJsonPath('data.open_role', 'buyer');
        $this->postJson("/api/deals/{$id}/accept")->assertOk();
        $this->postJson("/api/deals/{$id}/pay")->assertOk()->assertJsonPath('deal.status', 'PAYMENT_PENDING');

        // Buyer comes back from Stripe: still PAYMENT_PENDING (core rule 5)
        $this->get("/payment/{$id}/success")->assertOk();
        $this->assertSame('PAYMENT_PENDING', Deal::find($id)->status);

        // Stripe's signed webhook is what marks it paid
        $this->sendStripeWebhook($this->stripeEvent(Deal::find($id)))->assertOk();
        $this->assertSame('FUNDS_HELD', Deal::find($id)->status);

        return Deal::find($id);
    }

    private function ship(Deal $deal): void
    {
        Sanctum::actingAs($this->ali);
        $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'Pos Laju', 'tracking_number' => 'EP123MY', 'proof_photo' => UploadedFile::fake()->image('p.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        // The buyer records the unboxing video before confirming or disputing.
        Sanctum::actingAs($this->siti);
        $this->post("/api/deals/{$deal->id}/unboxing", [
            'video' => UploadedFile::fake()->create('unboxing.mp4', 2000, 'video/mp4'),
        ], ['Accept' => 'application/json'])->assertOk();
    }

    /** [from, to, actor name] for every timeline row, oldest first. */
    private function timeline(Deal $deal): array
    {
        return $deal->events()->with('actor')->get()
            ->map(fn ($e) => [$e->from_status, $e->to_status, $e->actor?->name ?? 'System'])
            ->all();
    }

    public function test_happy_path_create_to_seller_paid(): void
    {
        $deal = $this->dealWithFundsHeld();
        $this->ship($deal);

        Sanctum::actingAs($this->siti);
        $this->postJson("/api/deals/{$deal->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.seller_payout.status', 'pending');

        $this->actingAs($this->admin);
        Livewire::test(ViewDeal::class, ['record' => $deal->id])
            ->callAction('recordPayout', data: ['reference' => 'MBB-001'])
            ->assertHasNoActionErrors();

        Sanctum::actingAs($this->ali);
        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.seller_payout.status', 'paid')
            ->assertJsonPath('data.seller_payout.reference', 'MBB-001');

        $this->assertSame([
            [null, 'PENDING_ACCEPTANCE', 'Ali'],
            ['PENDING_ACCEPTANCE', 'AWAITING_PAYMENT', 'Siti'],
            ['AWAITING_PAYMENT', 'PAYMENT_PENDING', 'Siti'],
            ['PAYMENT_PENDING', 'FUNDS_HELD', 'System'],
            ['FUNDS_HELD', 'SHIPPED', 'Ali'],
            ['SHIPPED', 'SHIPPED', 'Siti'], // unboxing video uploaded
            ['SHIPPED', 'COMPLETED', 'Siti'],
        ], $this->timeline($deal));
        $this->assertCount(0, $this->gateway->refundCalls);
    }

    public function test_dispute_path_ends_in_refund_and_seller_suspended(): void
    {
        $deal = $this->dealWithFundsHeld();
        $this->ship($deal);

        Sanctum::actingAs($this->siti);
        $disputeId = $this->post("/api/deals/{$deal->id}/dispute", [
            'reason' => 'fake', 'description' => 'Serial number does not exist.',
            'evidence' => [UploadedFile::fake()->image('serial.jpg')],
        ], ['Accept' => 'application/json'])->assertOk()->json('data.dispute.id');

        Sanctum::actingAs($this->ali);
        $this->postJson("/api/disputes/{$disputeId}/respond", ['response' => 'It is genuine.'])->assertOk();

        $this->actingAs($this->admin);
        Livewire::test(ViewDispute::class, ['record' => $disputeId])
            ->callAction('refund', data: [
                'reason' => 'Serial check confirms a replica.',
                'moderate_target' => 'seller',
                'moderate_action' => 'suspend',
            ])
            ->assertHasNoActionErrors();

        // Both sides see the decision; the seller is now suspended
        Sanctum::actingAs($this->siti);
        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.status', 'REFUNDED')
            ->assertJsonPath('data.dispute.decision', 'refund')
            ->assertJsonPath('data.dispute.decision_reason', 'Serial check confirms a replica.');
        $this->assertSame('suspended', $this->ali->fresh()->account_status);
        $this->assertSame("pi_test_{$deal->id}", $this->gateway->refundCalls[0]['paymentIntentId']);

        $this->assertSame([
            [null, 'PENDING_ACCEPTANCE', 'Ali'],
            ['PENDING_ACCEPTANCE', 'AWAITING_PAYMENT', 'Siti'],
            ['AWAITING_PAYMENT', 'PAYMENT_PENDING', 'Siti'],
            ['PAYMENT_PENDING', 'FUNDS_HELD', 'System'],
            ['FUNDS_HELD', 'SHIPPED', 'Ali'],
            ['SHIPPED', 'SHIPPED', 'Siti'], // unboxing video uploaded
            ['SHIPPED', 'DISPUTED', 'Siti'],
            ['DISPUTED', 'REFUNDED', 'Admin'],
        ], $this->timeline($deal));
    }

    public function test_dispute_path_ends_in_release(): void
    {
        $deal = $this->dealWithFundsHeld();
        $this->ship($deal);

        Sanctum::actingAs($this->siti);
        $disputeId = $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'other', 'description' => 'Box missing'])
            ->assertOk()->json('data.dispute.id');

        $this->actingAs($this->admin);
        Livewire::test(ViewDispute::class, ['record' => $disputeId])
            ->callAction('release', data: ['reason' => 'Box was never part of the deal.'])
            ->assertHasNoActionErrors();

        $this->assertSame('COMPLETED', $deal->fresh()->status);
        $this->assertTrue($deal->fresh()->isSellerPayoutPending());
        $this->assertSame(['DISPUTED', 'COMPLETED', 'Admin'], last($this->timeline($deal)));
    }

    public function test_seller_cancels_after_payment_and_buyer_is_refunded(): void
    {
        $deal = $this->dealWithFundsHeld();

        Sanctum::actingAs($this->ali);
        $this->postJson("/api/deals/{$deal->id}/cancel", ['reason' => 'Dropped it'])->assertOk()->assertJsonPath('data.status', 'REFUNDED');

        $this->assertSame(['FUNDS_HELD', 'REFUNDED', 'Ali'], last($this->timeline($deal)));
    }

    public function test_cancel_before_payment(): void
    {
        Sanctum::actingAs($this->siti);
        $id = $this->postJson('/api/deals', [
            'role' => 'buyer', 'title' => 'MacBook Air', 'category' => 'laptop', 'item_condition' => 'like_new',
            'price' => '3200', 'inspection_days' => 2,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->ali);
        $this->postJson("/api/deals/{$id}/accept")->assertOk()->assertJsonPath('data.my_role', 'seller');
        $this->postJson("/api/deals/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELLED');

        $this->assertSame([
            [null, 'PENDING_ACCEPTANCE', 'Siti'],
            ['PENDING_ACCEPTANCE', 'AWAITING_PAYMENT', 'Ali'],
            ['AWAITING_PAYMENT', 'CANCELLED', 'Ali'],
        ], $this->timeline(Deal::find($id)));
    }

    public function test_expired_checkout_then_pay_again_with_a_new_session(): void
    {
        $deal = Deal::factory()->create(['creator_id' => $this->ali->id, 'seller_id' => $this->ali->id]);
        Sanctum::actingAs($this->siti);
        $this->postJson("/api/deals/{$deal->id}/accept")->assertOk();

        // First attempt: Siti never pays, Stripe expires the session
        $this->postJson("/api/deals/{$deal->id}/pay")->assertOk();
        $this->sendStripeWebhook($this->stripeEvent($deal->fresh(), 'checkout.session.expired', ['payment_status' => 'unpaid']))->assertOk();
        $this->gateway->sessionStatus['cs_test_1'] = 'expired';
        $this->assertSame('AWAITING_PAYMENT', $deal->fresh()->status);

        // Second attempt must create a NEW session with a NEW idempotency key
        $this->postJson("/api/deals/{$deal->id}/pay")->assertOk()->assertJsonPath('checkout_url', 'https://checkout.stripe.test/cs_test_2');
        $this->assertSame("deal-{$deal->id}-{$deal->code}-checkout-1", $this->gateway->checkoutCalls[0]['idempotencyKey']);
        $this->assertSame("deal-{$deal->id}-{$deal->code}-checkout-2", $this->gateway->checkoutCalls[1]['idempotencyKey']);

        // A late webhook for the OLD session must not mark the deal paid
        $this->sendStripeWebhook($this->stripeEvent($deal->fresh(), session: ['id' => 'cs_test_1']))->assertOk();
        $this->assertSame('PAYMENT_PENDING', $deal->fresh()->status);

        // The new session's payment does
        $this->sendStripeWebhook($this->stripeEvent($deal->fresh()))->assertOk();
        $this->assertSame('FUNDS_HELD', $deal->fresh()->status);
    }
}

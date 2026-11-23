<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Contracts\PushSender;
use App\Models\Deal;
use App\Models\DeviceToken;
use App\Models\User;
use App\Models\Verification;
use App\Services\DealStateMachine;
use App\Services\DisputeService;
use App\Services\PaymentService;
use App\Services\VerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SendsStripeWebhooks;
use Tests\Fakes\FakePaymentGateway;
use Tests\Fakes\FakePushSender;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase, SendsStripeWebhooks;

    private FakePushSender $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->push = new FakePushSender;
        $this->app->instance(PushSender::class, $this->push);
        $this->app->instance(PaymentGateway::class, new FakePaymentGateway);
    }

    /** A deal where seller and buyer each have one phone: tokens "seller-phone" and "buyer-phone". */
    private function deal(string $status, array $attributes = []): Deal
    {
        $deal = Deal::factory()->withBuyer($status)->create($attributes + ['stripe_payment_intent_id' => 'pi_1']);
        $deal->seller->deviceTokens()->create(['token' => 'seller-phone']);
        $deal->buyer->deviceTokens()->create(['token' => 'buyer-phone']);

        return $deal;
    }

    // ---------- Device registration ----------

    public function test_app_registers_and_removes_its_device_token(): void
    {
        $user = User::factory()->verified()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/devices', ['token' => 'abc123'])->assertOk();
        $this->postJson('/api/devices', ['token' => 'abc123'])->assertOk(); // registering twice is fine
        $this->assertSame(1, $user->deviceTokens()->count());

        $this->deleteJson('/api/devices', ['token' => 'abc123'])->assertOk();
        $this->assertSame(0, $user->deviceTokens()->count());
    }

    public function test_phone_moves_to_the_account_that_logged_in_last(): void
    {
        $ali = User::factory()->verified()->create();
        $siti = User::factory()->verified()->create();

        Sanctum::actingAs($ali);
        $this->postJson('/api/devices', ['token' => 'shared-phone'])->assertOk();
        Sanctum::actingAs($siti);
        $this->postJson('/api/devices', ['token' => 'shared-phone'])->assertOk();

        $this->assertSame($siti->id, DeviceToken::where('token', 'shared-phone')->value('user_id'));
    }

    public function test_device_endpoints_need_login(): void
    {
        $this->postJson('/api/devices', ['token' => 'x'])->assertUnauthorized();
    }

    // ---------- Who gets what ----------

    public function test_payment_received_notifies_both_sides(): void
    {
        $deal = $this->deal(Deal::STATUS_PAYMENT_PENDING, ['stripe_checkout_session_id' => 'cs_1']);

        $this->sendStripeWebhook($this->stripeEvent($deal->fresh()))->assertOk();

        $this->assertSame(['Payment received - ship now'], $this->push->titlesFor('seller-phone'));
        $this->assertSame(['Payment confirmed'], $this->push->titlesFor('buyer-phone'));
        $this->assertSame((string) $deal->id, $this->push->sent[0]['data']['deal_id']);
        $this->assertStringContainsString('Ship by', $this->push->sent[0]['body']);
    }

    public function test_shipping_notifies_the_buyer_with_courier_and_deadline(): void
    {
        $deal = $this->deal(Deal::STATUS_FUNDS_HELD, ['paid_at' => now()]);
        Sanctum::actingAs($deal->seller);
        $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'Pos Laju', 'tracking_number' => 'EP1', 'proof_photo' => UploadedFile::fake()->image('p.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(['Your item is on the way'], $this->push->titlesFor('buyer-phone'));
        $this->assertStringContainsString('Pos Laju (EP1)', $this->push->sent[0]['body']);
        $this->assertSame([], $this->push->titlesFor('seller-phone')); // the seller did it, no need to tell them
    }

    public function test_dispute_and_response_notify_the_other_side(): void
    {
        $deal = $this->giveUnboxingVideo($this->deal(Deal::STATUS_SHIPPED, ['shipped_at' => now()]));
        Sanctum::actingAs($deal->buyer);
        $disputeId = $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'x'])->json('data.dispute.id');
        Sanctum::actingAs($deal->seller);
        $this->postJson("/api/disputes/{$disputeId}/respond", ['response' => 'It was fine'])->assertOk();

        $this->assertSame(['Problem reported'], $this->push->titlesFor('seller-phone'));
        $this->assertSame(['The seller responded'], $this->push->titlesFor('buyer-phone'));
    }

    public function test_buyer_confirmation_tells_the_seller(): void
    {
        $deal = $this->giveUnboxingVideo($this->deal(Deal::STATUS_SHIPPED, ['shipped_at' => now()]));
        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/deals/{$deal->id}/confirm")->assertOk();

        $this->assertSame(['Buyer confirmed the item'], $this->push->titlesFor('seller-phone'));
    }

    public function test_automatic_release_and_refund_tell_both_sides(): void
    {
        $shipped = $this->deal(Deal::STATUS_SHIPPED, ['shipped_at' => now(), 'inspection_days' => 1]);
        $this->travel(2)->days();
        $this->artisan('deals:process-deadlines');

        $this->assertSame(['Payment released'], $this->push->titlesFor('seller-phone'));
        $this->assertSame(['Deal completed automatically'], $this->push->titlesFor('buyer-phone'));

        $this->push->sent = [];
        DeviceToken::query()->delete();
        $paid = $this->deal(Deal::STATUS_FUNDS_HELD, ['paid_at' => now()]);
        $this->travel(6)->days();
        $this->artisan('deals:process-deadlines');

        $this->assertSame(['You have been refunded'], $this->push->titlesFor('buyer-phone'));
        $this->assertStringContainsString('did not ship in time', $this->push->sent[0]['body']);
        $this->assertSame(['Deal refunded'], $this->push->titlesFor('seller-phone'));
    }

    public function test_admin_dispute_decision_tells_both_sides(): void
    {
        $deal = $this->deal(Deal::STATUS_DISPUTED, ['shipped_at' => now()]);
        $dispute = $deal->dispute()->create(['raised_by' => $deal->buyer_id, 'reason' => 'fake', 'description' => 'x', 'status' => 'open']);

        app(DisputeService::class)->resolve($dispute, User::factory()->admin()->create(), 'refund', 'Replica');

        $this->assertSame(['You have been refunded'], $this->push->titlesFor('buyer-phone'));
        $this->assertStringContainsString('Admin decided a full refund', $this->push->sent[0]['body']);
        $this->assertSame(['Deal refunded'], $this->push->titlesFor('seller-phone'));
    }

    public function test_cancel_tells_only_the_other_party(): void
    {
        $deal = $this->deal(Deal::STATUS_AWAITING_PAYMENT);
        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/deals/{$deal->id}/cancel")->assertOk();

        $this->assertSame(['Deal cancelled'], $this->push->titlesFor('seller-phone'));
        $this->assertSame([], $this->push->titlesFor('buyer-phone'));
    }

    public function test_joining_tells_the_creator(): void
    {
        $deal = Deal::factory()->create();
        $deal->seller->deviceTokens()->create(['token' => 'seller-phone']);
        Sanctum::actingAs($joiner = User::factory()->verified()->create(['name' => 'Siti']));

        $this->postJson("/api/deals/{$deal->id}/accept")->assertOk();

        $this->assertSame(['Siti joined your deal'], $this->push->titlesFor('seller-phone'));
    }

    public function test_verification_result_and_payout_are_notified(): void
    {
        $user = User::factory()->pendingVerification()->create();
        $user->deviceTokens()->create(['token' => 'user-phone']);
        $admin = User::factory()->admin()->create();
        app(VerificationService::class)->reject(Verification::factory()->for($user)->create(), $admin, 'IC blurry');
        $this->assertSame(['Verification rejected'], $this->push->titlesFor('user-phone'));

        $deal = $this->deal(Deal::STATUS_COMPLETED);
        app(PaymentService::class)->recordSellerPayout($deal, $admin, 'MBB-1');
        $this->assertSame(['Payout sent'], $this->push->titlesFor('seller-phone'));
    }

    // ---------- Safety ----------

    public function test_nothing_is_sent_if_the_action_is_rolled_back(): void
    {
        $deal = $this->deal(Deal::STATUS_AWAITING_PAYMENT);

        try {
            DB::transaction(function () use ($deal) {
                app(DealStateMachine::class)->transition($deal, Deal::STATUS_CANCELLED, $deal->buyer);
                throw new \RuntimeException('something later failed');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame('AWAITING_PAYMENT', $deal->fresh()->status);
        $this->assertSame([], $this->push->sent);
    }

    public function test_uninstalled_phone_is_forgotten(): void
    {
        $deal = $this->deal(Deal::STATUS_AWAITING_PAYMENT);
        $this->push->invalidTokens = ['seller-phone'];
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/cancel")->assertOk();

        $this->assertDatabaseMissing('device_tokens', ['token' => 'seller-phone']);
    }

    public function test_a_failing_push_never_breaks_the_action(): void
    {
        $this->app->instance(PushSender::class, new class implements PushSender
        {
            public function send(string $token, string $title, string $body, array $data = []): string
            {
                throw new \RuntimeException('Firebase is down');
            }
        });
        $deal = $this->giveUnboxingVideo($this->deal(Deal::STATUS_SHIPPED, ['shipped_at' => now()]));
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/confirm")->assertOk()->assertJsonPath('data.status', 'COMPLETED');
    }
}

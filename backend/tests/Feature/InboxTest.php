<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Contracts\PushSender;
use App\Models\Deal;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SendsStripeWebhooks;
use Tests\Fakes\FakePaymentGateway;
use Tests\Fakes\FakePushSender;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use RefreshDatabase, SendsStripeWebhooks;

    public function test_notify_saves_the_message_even_without_a_device(): void
    {
        $user = User::factory()->verified()->create();

        app(Notifier::class)->notify($user, 'Payout sent', 'Text', ['deal_id' => 7]);

        $this->assertDatabaseHas('inbox_messages', [
            'user_id' => $user->id,
            'title' => 'Payout sent',
            'deal_id' => 7,
            'read_at' => null,
        ]);
    }

    public function test_message_is_saved_before_a_failing_push(): void
    {
        $this->app->instance(PushSender::class, new class implements PushSender {
            public function send(string $token, string $title, string $body, array $data = []): string
            {
                throw new \RuntimeException('Firebase is down');
            }
        });
        $user = User::factory()->verified()->create();
        $user->deviceTokens()->create(['token' => 'phone']);

        app(Notifier::class)->notify($user, 'Payout sent', 'Text', ['screen' => 'home']);

        $this->assertDatabaseHas('inbox_messages', ['user_id' => $user->id, 'title' => 'Payout sent', 'screen' => 'home']);
    }

    public function test_a_deal_status_change_lands_in_both_inboxes(): void
    {
        $this->app->instance(PushSender::class, new FakePushSender);
        $this->app->instance(PaymentGateway::class, new FakePaymentGateway);
        $deal = Deal::factory()->withBuyer(Deal::STATUS_PAYMENT_PENDING)->create([
            'stripe_payment_intent_id' => 'pi_1',
            'stripe_checkout_session_id' => 'cs_1',
        ]);

        $this->sendStripeWebhook($this->stripeEvent($deal->fresh()))->assertOk();

        $this->assertDatabaseHas('inbox_messages', ['user_id' => $deal->seller_id, 'title' => 'Payment received - ship now', 'deal_id' => $deal->id]);
        $this->assertDatabaseHas('inbox_messages', ['user_id' => $deal->buyer_id, 'title' => 'Payment confirmed', 'deal_id' => $deal->id]);
    }
}

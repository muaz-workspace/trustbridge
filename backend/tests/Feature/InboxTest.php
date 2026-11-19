<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Contracts\PushSender;
use App\Models\Deal;
use App\Models\User;
use App\Models\InboxMessage;
use App\Services\Notifier;
use App\Services\UserDeletionService;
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
        $sender = new class implements PushSender {
            public int $calls = 0;

            public function send(string $token, string $title, string $body, array $data = []): string
            {
                $this->calls++;
                throw new \RuntimeException('Firebase is down');
            }
        };
        $this->app->instance(PushSender::class, $sender);
        $user = User::factory()->verified()->create();
        $user->deviceTokens()->create(['token' => 'phone']);

        app(Notifier::class)->notify($user, 'Payout sent', 'Text', ['screen' => 'home']);

        $this->assertDatabaseHas('inbox_messages', ['user_id' => $user->id, 'title' => 'Payout sent', 'screen' => 'home']);
        $this->assertSame(1, $sender->calls);
    }

    public function test_notify_without_data_saves_null_deal_and_screen(): void
    {
        $user = User::factory()->verified()->create();

        app(Notifier::class)->notify($user, 'Hello', 'Text');

        $this->assertDatabaseHas('inbox_messages', ['user_id' => $user->id, 'title' => 'Hello', 'deal_id' => null, 'screen' => null]);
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

    public function test_list_shows_only_my_messages_newest_first(): void
    {
        $me = User::factory()->verified()->create();
        $other = User::factory()->verified()->create();
        // The newer message is inserted first, so the older one has the HIGHER id: only created_at can put New first.
        InboxMessage::create(['user_id' => $me->id, 'title' => 'New', 'body' => 'b', 'deal_id' => 5, 'screen' => 'deal']);
        $old = new InboxMessage(['user_id' => $me->id, 'title' => 'Old', 'body' => 'b']);
        $old->forceFill(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()])->save();
        InboxMessage::create(['user_id' => $other->id, 'title' => 'Secret', 'body' => 'b']);

        $response = $this->actingAs($me)->getJson('/api/notifications')->assertOk();

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'New')
            ->assertJsonPath('data.0.deal_id', 5)
            ->assertJsonPath('data.0.read', false)
            ->assertJsonPath('data.1.title', 'Old')
            ->assertJsonPath('unread_count', 2);
        $this->assertStringNotContainsString('Secret', $response->getContent());
    }

    public function test_list_is_capped_at_50(): void
    {
        $me = User::factory()->verified()->create();
        for ($i = 0; $i < 55; $i++) {
            InboxMessage::create(['user_id' => $me->id, 'title' => "Message $i", 'body' => 'b']);
        }

        $this->actingAs($me)->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonCount(50, 'data')
            ->assertJsonPath('unread_count', 55);
    }

    public function test_mark_read_sets_read_at_and_count_goes_to_zero(): void
    {
        $me = User::factory()->verified()->create();
        $other = User::factory()->verified()->create();
        InboxMessage::create(['user_id' => $me->id, 'title' => 'A', 'body' => 'b']);
        InboxMessage::create(['user_id' => $me->id, 'title' => 'B', 'body' => 'b']);
        InboxMessage::create(['user_id' => $other->id, 'title' => 'C', 'body' => 'b']);
        $this->actingAs($me)->getJson('/api/me/summary')->assertJsonPath('unread_notifications', 2);

        $this->actingAs($me)->postJson('/api/notifications/read')
            ->assertOk()
            ->assertJson(['message' => 'Marked as read.', 'unread_count' => 0]);

        $this->assertSame(0, $me->inboxMessages()->whereNull('read_at')->count());
        $this->assertSame(1, $other->inboxMessages()->whereNull('read_at')->count());
        $this->actingAs($me)->getJson('/api/me/summary')->assertJsonPath('unread_notifications', 0);
        $this->actingAs($me)->getJson('/api/notifications')->assertJsonPath('data.0.read', true);
    }

    public function test_anonymised_user_loses_inbox_messages(): void
    {
        $user = User::factory()->verified()->withPayout()->create();
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $user->id, 'seller_id' => $user->id, 'seller_paid_at' => now()]);
        InboxMessage::create(['user_id' => $user->id, 'title' => 'A', 'body' => 'b']);
        $super = User::factory()->admin()->create();

        $this->assertSame('anonymised', app(UserDeletionService::class)->delete($user, $super, 'PDPA request'));

        $this->assertSame(0, InboxMessage::where('user_id', $user->id)->count());
    }

    public function test_anonymised_users_name_is_replaced_in_other_users_inbox_rows(): void
    {
        $user = User::factory()->verified()->withPayout()->create(['name' => 'Ali Seller']);
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $user->id, 'seller_id' => $user->id, 'seller_paid_at' => now()]);
        $other = User::factory()->verified()->create();
        InboxMessage::create(['user_id' => $other->id, 'deal_id' => $deal->id, 'title' => 'Ali Seller rated you', 'body' => 'Ali Seller left 5 stars.']);
        $super = User::factory()->admin()->create();

        app(UserDeletionService::class)->delete($user, $super, 'PDPA request');

        $row = InboxMessage::where('user_id', $other->id)->first();
        $this->assertSame("Deleted user #{$user->id} rated you", $row->title);
        $this->assertStringNotContainsString('Ali Seller', $row->body);
        $this->assertStringContainsString("Deleted user #{$user->id}", $row->body);
    }

    public function test_guests_cannot_read_the_inbox(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->postJson('/api/notifications/read')->assertUnauthorized();
    }
}

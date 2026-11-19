<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DealApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function seller(): User
    {
        return User::factory()->verified()->withPayout()->create();
    }

    private function dealData(array $overrides = []): array
    {
        return array_merge([
            'role' => 'seller',
            'title' => 'Fujifilm X-T4',
            'description' => 'Like new, with box.',
            'category' => 'camera',
            'item_condition' => 'like_new',
            'price' => '5200.50',
            'inspection_days' => 3,
        ], $overrides);
    }

    // ---------- Create ----------

    public function test_seller_creates_deal_with_photos(): void
    {
        $seller = $this->seller();
        Sanctum::actingAs($seller);

        $response = $this->post('/api/deals', $this->dealData([
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ]), ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'PENDING_ACCEPTANCE')
            ->assertJsonPath('data.my_role', 'seller')
            ->assertJsonPath('data.open_role', 'buyer')
            ->assertJsonPath('data.price', '5200.50')
            ->assertJsonPath('data.available_actions', ['cancel'])
            ->assertJsonCount(2, 'data.photos')
            ->assertJsonPath('data.timeline.0.to_status', 'PENDING_ACCEPTANCE');

        $deal = Deal::first();
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $deal->code);
        $this->assertSame($seller->id, $deal->seller_id);
        $this->assertNull($deal->buyer_id);
        Storage::disk('local')->assertExists($deal->photos->pluck('path')->all());
    }

    public function test_buyer_creates_deal_without_payout_account(): void
    {
        $buyer = User::factory()->verified()->create(); // no stripe account needed to buy
        Sanctum::actingAs($buyer);

        $this->postJson('/api/deals', $this->dealData(['role' => 'buyer']))
            ->assertCreated()
            ->assertJsonPath('data.my_role', 'buyer')
            ->assertJsonPath('data.open_role', 'seller');

        $this->assertSame($buyer->id, Deal::first()->buyer_id);
    }

    public function test_cannot_create_as_seller_without_payout(): void
    {
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->postJson('/api/deals', $this->dealData())
            ->assertForbidden()
            ->assertJsonPath('error_code', 'PAYOUT_NOT_READY');

        $this->assertDatabaseCount('deals', 0);
    }

    public function test_unverified_user_cannot_create(): void
    {
        Sanctum::actingAs(User::factory()->withPayout()->create());

        $this->postJson('/api/deals', $this->dealData())
            ->assertForbidden()
            ->assertJsonPath('error_code', 'NOT_VERIFIED');
    }

    public function test_suspended_user_cannot_create(): void
    {
        Sanctum::actingAs(User::factory()->verified()->suspended()->withPayout()->create());

        $this->postJson('/api/deals', $this->dealData())
            ->assertForbidden()
            ->assertJsonPath('error_code', 'ACCOUNT_SUSPENDED');
    }

    public function test_create_validates_input(): void
    {
        Sanctum::actingAs($this->seller());

        $this->postJson('/api/deals', $this->dealData([
            'role' => 'middleman',
            'price' => '1.00',
            'inspection_days' => 30,
            'category' => 'car',
            'photos' => array_fill(0, 6, UploadedFile::fake()->image('x.jpg')),
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'price', 'inspection_days', 'category', 'photos']);
    }

    public function test_user_cannot_set_status_or_parties_when_creating(): void
    {
        $seller = $this->seller();
        $other = User::factory()->verified()->create();
        Sanctum::actingAs($seller);

        $this->postJson('/api/deals', $this->dealData([
            'status' => 'COMPLETED',
            'buyer_id' => $other->id,
        ]))->assertCreated();

        $deal = Deal::first();
        $this->assertSame('PENDING_ACCEPTANCE', $deal->status);
        $this->assertNull($deal->buyer_id);
    }

    // ---------- Preview by code ----------

    public function test_verified_user_can_preview_open_deal_by_code(): void
    {
        $deal = Deal::factory()->create();
        $deal->seller->forceFill(['account_status' => 'flagged'])->save();
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson('/api/deals/code/'.strtolower($deal->code)) // code is case-insensitive
            ->assertOk()
            ->assertJsonPath('data.id', $deal->id)
            ->assertJsonPath('data.my_role', null)
            ->assertJsonPath('data.open_role', 'buyer')
            ->assertJsonPath('data.seller.is_verified', true)
            ->assertJsonPath('data.seller.is_flagged', true) // app shows "Flagged by admin" warning
            ->assertJsonPath('data.available_actions', [])
            ->assertJsonMissingPath('data.seller.email')
            ->assertJsonMissingPath('data.timeline');
    }

    public function test_preview_of_taken_deal_is_refused_for_outsiders(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson("/api/deals/code/{$deal->code}")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'DEAL_NOT_OPEN');
    }

    public function test_preview_unknown_code(): void
    {
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson('/api/deals/code/ZZZZZZ')->assertNotFound()->assertJsonPath('error_code', 'DEAL_NOT_FOUND');
    }

    public function test_unverified_user_cannot_preview(): void
    {
        $deal = Deal::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/deals/code/{$deal->code}")->assertForbidden();
    }

    // ---------- Accept ----------

    public function test_buyer_joins_seller_created_deal(): void
    {
        $deal = Deal::factory()->create();
        $buyer = User::factory()->verified()->create();
        Sanctum::actingAs($buyer);

        $this->postJson("/api/deals/{$deal->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'AWAITING_PAYMENT')
            ->assertJsonPath('data.my_role', 'buyer')
            ->assertJsonPath('data.open_role', null)
            ->assertJsonPath('data.available_actions', ['pay', 'cancel']);

        $deal->refresh();
        $this->assertSame($buyer->id, $deal->buyer_id);
        $this->assertNotNull($deal->accepted_at);
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'actor_id' => $buyer->id,
            'from_status' => 'PENDING_ACCEPTANCE', 'to_status' => 'AWAITING_PAYMENT',
        ]);
    }

    public function test_seller_joins_buyer_created_deal(): void
    {
        $buyer = User::factory()->verified()->create();
        $deal = Deal::factory()->create(['creator_id' => $buyer->id, 'seller_id' => null, 'buyer_id' => $buyer->id]);
        $seller = $this->seller();
        Sanctum::actingAs($seller);

        $this->postJson("/api/deals/{$deal->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.my_role', 'seller');

        $this->assertSame($seller->id, $deal->fresh()->seller_id);
    }

    public function test_joining_as_seller_needs_payout(): void
    {
        $buyer = User::factory()->verified()->create();
        $deal = Deal::factory()->create(['creator_id' => $buyer->id, 'seller_id' => null, 'buyer_id' => $buyer->id]);
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->postJson("/api/deals/{$deal->id}/accept")
            ->assertForbidden()
            ->assertJsonPath('error_code', 'PAYOUT_NOT_READY');

        $this->assertSame('PENDING_ACCEPTANCE', $deal->fresh()->status);
        $this->assertNull($deal->fresh()->seller_id);
    }

    public function test_creator_cannot_join_own_deal(): void
    {
        $deal = Deal::factory()->create();
        Sanctum::actingAs($deal->creator);

        $this->postJson("/api/deals/{$deal->id}/accept")
            ->assertForbidden()
            ->assertJsonPath('error_code', 'CANNOT_JOIN_OWN_DEAL');
    }

    public function test_cannot_join_deal_that_already_has_both_parties(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->postJson("/api/deals/{$deal->id}/accept")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'DEAL_NOT_OPEN');
    }

    public function test_unverified_user_cannot_join(): void
    {
        $deal = Deal::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/deals/{$deal->id}/accept")->assertForbidden()->assertJsonPath('error_code', 'NOT_VERIFIED');
        $this->assertNull($deal->fresh()->buyer_id);
    }

    // ---------- Cancel ----------

    public function test_creator_cancels_before_anyone_joins(): void
    {
        $deal = Deal::factory()->create();
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/deals/{$deal->id}/cancel", ['reason' => 'Sold elsewhere'])
            ->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.available_actions', []);

        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'to_status' => 'CANCELLED', 'note' => 'Cancelled by seller: Sold elsewhere',
        ]);
    }

    public function test_buyer_cancels_while_awaiting_payment(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELLED');
    }

    public function test_outsider_cannot_cancel(): void
    {
        $deal = Deal::factory()->create();
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->postJson("/api/deals/{$deal->id}/cancel")->assertForbidden()->assertJsonPath('error_code', 'NOT_A_PARTY');
        $this->assertSame('PENDING_ACCEPTANCE', $deal->fresh()->status);
    }

    public function test_cannot_cancel_after_payment(): void
    {
        foreach ([Deal::STATUS_PAYMENT_PENDING, Deal::STATUS_FUNDS_HELD, Deal::STATUS_SHIPPED, Deal::STATUS_DISPUTED] as $status) {
            $deal = Deal::factory()->withBuyer($status)->create();
            Sanctum::actingAs($deal->buyer);

            $this->postJson("/api/deals/{$deal->id}/cancel")
                ->assertStatus(409)
                ->assertJsonPath('error_code', 'CANNOT_CANCEL');

            $this->assertSame($status, $deal->fresh()->status);
        }
    }

    public function test_cannot_cancel_a_closed_deal(): void
    {
        foreach (Deal::FINAL_STATUSES as $status) {
            $deal = Deal::factory()->withBuyer($status)->create();
            Sanctum::actingAs($deal->seller);

            $this->postJson("/api/deals/{$deal->id}/cancel")
                ->assertStatus(409)
                ->assertJsonPath('error_code', 'DEAL_CLOSED');
        }
    }

    // ---------- List and show ----------

    public function test_list_shows_only_my_deals_with_role_filter(): void
    {
        $me = $this->seller();
        Deal::factory()->create(['creator_id' => $me->id, 'seller_id' => $me->id]);   // I sell
        Deal::factory()->withBuyer()->create(['buyer_id' => $me->id]);                  // I buy
        Deal::factory()->create();                                                      // someone else's
        Sanctum::actingAs($me);

        $this->getJson('/api/deals')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/deals?role=seller')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.my_role', 'seller');
        $this->getJson('/api/deals?role=buyer')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.my_role', 'buyer');
    }

    public function test_party_sees_deal_with_timeline(): void
    {
        $deal = Deal::factory()->create();
        $buyer = User::factory()->verified()->create();
        Sanctum::actingAs($buyer);
        $this->postJson("/api/deals/{$deal->id}/accept")->assertOk();

        $this->getJson("/api/deals/{$deal->id}")
            ->assertOk()
            ->assertJsonPath('data.timeline.0.to_status', 'AWAITING_PAYMENT')
            ->assertJsonPath('data.timeline.0.actor', $buyer->name);
    }

    public function test_outsider_cannot_see_deal(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson("/api/deals/{$deal->id}")->assertForbidden()->assertJsonPath('error_code', 'NOT_A_PARTY');
    }

    public function test_suspended_party_can_still_view_and_cancel(): void
    {
        $deal = Deal::factory()->withBuyer()->create();
        $deal->buyer->forceFill(['account_status' => 'suspended'])->save();
        Sanctum::actingAs($deal->buyer->fresh());

        $this->getJson("/api/deals/{$deal->id}")->assertOk();
        $this->postJson("/api/deals/{$deal->id}/cancel")->assertOk();
    }

    // ---------- Photos ----------

    public function test_photo_link_works_only_with_valid_signature(): void
    {
        Sanctum::actingAs($this->seller());
        $url = $this->post('/api/deals', $this->dealData(['photos' => [UploadedFile::fake()->image('a.jpg')]]),
            ['Accept' => 'application/json'])->json('data.photos.0.url');

        $this->get($url)->assertOk();                                            // signed link works without a token
        $this->get(preg_replace('/signature=[^&]+/', 'signature=fake', $url))->assertForbidden(); // tampered
        $this->get(strtok($url, '?'))->assertForbidden();                        // no signature

        $this->travel(61)->minutes();
        $this->get($url)->assertForbidden();                                     // expired
    }

    public function test_missing_deal_gives_a_friendly_404_message(): void
    {
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson('/api/deals/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'This item no longer exists.']);
    }
}

<?php

namespace Tests\Feature;

use App\Contracts\PushSender;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Fakes\FakePushSender;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private FakePushSender $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->push = new FakePushSender;
        $this->app->instance(PushSender::class, $this->push);
    }

    public function test_both_parties_rate_each_other_after_completion(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $deal->seller->deviceTokens()->create(['token' => 'seller-phone']);

        Sanctum::actingAs($deal->buyer);
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.available_actions', ['review']);
        $this->postJson("/api/deals/{$deal->id}/review", ['rating' => 5, 'comment' => 'Fast shipping, item as described.'])
            ->assertOk()
            ->assertJsonPath('data.reviews.mine.rating', 5)
            ->assertJsonPath('data.reviews.theirs', null)
            ->assertJsonPath('data.available_actions', []);

        Sanctum::actingAs($deal->seller);
        $this->postJson("/api/deals/{$deal->id}/review", ['rating' => 4])
            ->assertOk()
            ->assertJsonPath('data.reviews.mine.rating', 4)
            ->assertJsonPath('data.reviews.theirs.rating', 5)
            ->assertJsonPath('data.reviews.theirs.comment', 'Fast shipping, item as described.');

        $this->assertDatabaseHas('reviews', ['deal_id' => $deal->id, 'reviewer_id' => $deal->buyer_id, 'reviewee_id' => $deal->seller_id, 'rating' => 5]);
        $this->assertDatabaseHas('reviews', ['deal_id' => $deal->id, 'reviewer_id' => $deal->seller_id, 'reviewee_id' => $deal->buyer_id, 'rating' => 4]);
        $this->assertSame(["{$deal->buyer->name} rated you ★★★★★"], $this->push->titlesFor('seller-phone'));
    }

    public function test_refunded_deals_can_be_rated_too(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_REFUNDED)->create();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/review", ['rating' => 1, 'comment' => 'Never shipped.'])->assertOk();
    }

    public function test_cannot_rate_before_the_deal_ends(): void
    {
        foreach ([Deal::STATUS_AWAITING_PAYMENT, Deal::STATUS_FUNDS_HELD, Deal::STATUS_SHIPPED, Deal::STATUS_DISPUTED, Deal::STATUS_CANCELLED] as $status) {
            $deal = Deal::factory()->withBuyer($status)->create(['shipped_at' => now()]);
            Sanctum::actingAs($deal->buyer);

            $this->postJson("/api/deals/{$deal->id}/review", ['rating' => 5])
                ->assertStatus(409)->assertJsonPath('error_code', 'DEAL_NOT_FINISHED');
        }
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_only_once_per_person_per_deal(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/deals/{$deal->id}/review", ['rating' => 5])->assertOk();

        $this->postJson("/api/deals/{$deal->id}/review", ['rating' => 1])
            ->assertStatus(409)->assertJsonPath('error_code', 'ALREADY_REVIEWED');
        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_outsider_cannot_rate_and_rating_is_validated(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();

        Sanctum::actingAs(User::factory()->verified()->create());
        $this->postJson("/api/deals/{$deal->id}/review", ['rating' => 5])->assertForbidden();

        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/deals/{$deal->id}/review", ['rating' => 6, 'comment' => str_repeat('x', 501)])
            ->assertUnprocessable()->assertJsonValidationErrors(['rating', 'comment']);
    }

    public function test_average_rating_is_shown_to_people_joining_a_deal(): void
    {
        $seller = User::factory()->verified()->withPayout()->create();
        foreach ([5, 4, 4] as $stars) {
            $old = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $seller->id, 'seller_id' => $seller->id]);
            $old->reviews()->create(['reviewer_id' => $old->buyer_id, 'reviewee_id' => $seller->id, 'rating' => $stars]);
        }
        $open = Deal::factory()->create(['creator_id' => $seller->id, 'seller_id' => $seller->id]);
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson("/api/deals/code/{$open->code}")
            ->assertJsonPath('data.seller.rating.average', 4.3)
            ->assertJsonPath('data.seller.rating.count', 3);
    }

    public function test_new_user_has_no_rating_yet(): void
    {
        $open = Deal::factory()->create();
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson("/api/deals/code/{$open->code}")
            ->assertJsonPath('data.seller.rating.average', null)
            ->assertJsonPath('data.seller.rating.count', 0);
    }

    public function test_admin_sees_reviews_on_the_user_page(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $deal->reviews()->create(['reviewer_id' => $deal->buyer_id, 'reviewee_id' => $deal->seller_id, 'rating' => 2, 'comment' => 'Item had scratches']);
        $this->actingAs(User::factory()->admin()->create());

        $this->get("/admin/users/{$deal->seller_id}")->assertOk()->assertSee('Item had scratches')->assertSee('★ 2 from 1 review(s)');
        Livewire::test(ViewUser::class, ['record' => $deal->seller_id])->assertOk();
    }
}

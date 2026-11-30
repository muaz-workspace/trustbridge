<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\InboxMessage;
use App\Models\User;
use App\Services\DisputeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/**
 * Compulsory unboxing video: after the seller ships, the buyer must record a video in the app while
 * opening the parcel, BEFORE they can confirm or raise a dispute. Admin decisions and the automatic
 * release at the end of the inspection period do not need it.
 */
class UnboxingVideoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->app->instance(PaymentGateway::class, new FakePaymentGateway);
    }

    private function shippedDeal(array $attributes = []): Deal
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()] + $attributes);
        $deal->shipment()->create(['courier' => 'J&T', 'tracking_number' => 'JT1', 'shipped_at' => $deal->shipped_at]);

        return $deal;
    }

    private function upload(Deal $deal, ?UploadedFile $video = null)
    {
        return $this->post("/api/deals/{$deal->id}/unboxing", [
            'video' => $video ?? UploadedFile::fake()->create('unboxing.mp4', 2000, 'video/mp4'),
        ], ['Accept' => 'application/json']);
    }

    // ---------- Upload ----------

    public function test_buyer_uploads_the_video_and_then_can_confirm_or_dispute(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);

        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.available_actions', ['record_unboxing']);

        $this->upload($deal)
            ->assertOk()
            ->assertJsonPath('data.status', 'SHIPPED')
            ->assertJsonPath('data.available_actions', ['confirm', 'dispute']);

        $shipment = $deal->shipment->fresh();
        Storage::disk('local')->assertExists($shipment->unboxing_video_path);
        $this->assertNotNull($shipment->unboxing_uploaded_at);
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'actor_id' => $deal->buyer_id,
            'from_status' => 'SHIPPED', 'to_status' => 'SHIPPED', 'note' => 'Buyer uploaded the unboxing video',
        ]);
        $this->assertDatabaseHas('inbox_messages', ['user_id' => $deal->seller_id, 'title' => 'Unboxing video recorded']);
    }

    public function test_seller_cannot_upload_the_video(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->seller);

        $this->upload($deal)->assertForbidden()->assertJsonPath('error_code', 'NOT_THE_BUYER');
        $this->assertNull($deal->shipment->fresh()->unboxing_video_path);
    }

    public function test_video_only_after_shipping(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        Sanctum::actingAs($deal->buyer);

        $this->upload($deal)->assertStatus(409)->assertJsonPath('error_code', 'NOT_SHIPPED');
    }

    public function test_video_only_once(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);
        $this->upload($deal)->assertOk();
        $first = $deal->shipment->fresh()->unboxing_video_path;

        $this->upload($deal)->assertStatus(409)->assertJsonPath('error_code', 'UNBOXING_ALREADY_UPLOADED');
        $this->assertSame($first, $deal->shipment->fresh()->unboxing_video_path);
        $this->assertCount(1, Storage::disk('local')->allFiles("deals/{$deal->code}/unboxing"));
    }

    public function test_video_not_accepted_after_the_inspection_period(): void
    {
        $deal = $this->shippedDeal(['inspection_days' => 3]);
        Sanctum::actingAs($deal->buyer);
        $this->travel(4)->days();

        $this->upload($deal)->assertStatus(409)->assertJsonPath('error_code', 'INSPECTION_PERIOD_OVER');
        // No dispute is possible any more, so confirming (= the automatic release, sooner) needs no video
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.available_actions', ['confirm']);
        $this->postJson("/api/deals/{$deal->id}/confirm")->assertOk()->assertJsonPath('data.status', 'COMPLETED');
    }

    public function test_upload_racing_the_auto_release_is_refused(): void
    {
        // The request read the deal while it was SHIPPED; the scheduler completed it before the save.
        $deal = $this->shippedDeal();
        $stale = Deal::find($deal->id);
        Deal::whereKey($deal->id)->update(['status' => Deal::STATUS_COMPLETED]);

        try {
            app(\App\Services\DealService::class)->uploadUnboxingVideo($stale, $deal->buyer, UploadedFile::fake()->create('u.mp4', 500, 'video/mp4'));
            $this->fail('The upload should have been refused.');
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->assertSame('NOT_SHIPPED', $e->errorCode);
        }

        $this->assertNull($deal->shipment->fresh()->unboxing_video_path);
        $this->assertSame([], Storage::disk('local')->allFiles("deals/{$deal->code}/unboxing")); // stored file removed again
        $this->assertDatabaseMissing('transaction_events', ['deal_id' => $deal->id, 'note' => 'Buyer uploaded the unboxing video']);
    }

    public function test_only_video_files_are_accepted(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);

        $this->upload($deal, UploadedFile::fake()->image('photo.jpg'))->assertUnprocessable()->assertJsonValidationErrors('video');
        $this->upload($deal, UploadedFile::fake()->create('big.mp4', 70 * 1024, 'video/mp4'))->assertUnprocessable(); // over 60 MB
    }

    // ---------- The gate ----------

    public function test_buyer_cannot_confirm_without_the_video(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/confirm")
            ->assertStatus(409)->assertJsonPath('error_code', 'UNBOXING_VIDEO_REQUIRED');
        $this->assertSame('SHIPPED', $deal->fresh()->status);
    }

    public function test_buyer_cannot_dispute_without_the_video(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'Cracked'])
            ->assertStatus(409)->assertJsonPath('error_code', 'UNBOXING_VIDEO_REQUIRED');
        $this->assertSame('SHIPPED', $deal->fresh()->status);
        $this->assertNull($deal->fresh()->dispute);
    }

    public function test_auto_release_still_happens_without_a_video(): void
    {
        $deal = $this->shippedDeal(['inspection_days' => 3]);
        $this->travel(4)->days();

        $this->artisan('deals:process-deadlines')->assertExitCode(0);

        $this->assertSame('COMPLETED', $deal->fresh()->status);
    }

    public function test_admin_release_does_not_need_the_video(): void
    {
        // A dispute reopened after a return (or older data) may have no video; the admin still decides.
        $deal = $this->giveUnboxingVideo($this->shippedDeal());
        Sanctum::actingAs($deal->buyer);
        $disputeId = $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'Cracked'])
            ->assertOk()->json('data.dispute.id');
        $deal->shipment->forceFill(['unboxing_video_path' => null])->save();

        $admin = User::factory()->admin()->create();
        app(DisputeService::class)->resolve(Dispute::find($disputeId), $admin, 'release', 'Item was fine in the photos.');

        $this->assertSame('COMPLETED', $deal->fresh()->status);
    }

    public function test_deal_list_loads_shipments_in_one_query(): void
    {
        $buyer = User::factory()->create();
        $count = function () use ($buyer) {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            Sanctum::actingAs($buyer);
            $this->getJson('/api/deals')->assertOk();

            return collect(\Illuminate\Support\Facades\DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `shipments`'))->count();
        };

        $this->shippedDeal(['buyer_id' => $buyer->id]);
        $one = $count();
        foreach (range(1, 3) as $i) {
            $this->shippedDeal(['buyer_id' => $buyer->id]);
        }

        $this->assertSame($one, $count(), 'one query for all shipments, not one per deal');
    }

    // ---------- Who sees the video ----------

    public function test_buyer_sees_the_video_and_the_seller_only_after_a_dispute(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);
        $url = $this->upload($deal)->json('data.shipment.unboxing_video_url');
        $this->assertNotNull($url);
        $this->get($url)->assertOk();
        $this->get(strtok($url, '?'))->assertForbidden(); // the link must be signed

        Sanctum::actingAs($deal->seller);
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.shipment.unboxing_video_url', null);

        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'Cracked'])->assertOk();

        Sanctum::actingAs($deal->seller);
        $this->assertNotNull($this->getJson("/api/deals/{$deal->id}")->json('data.shipment.unboxing_video_url'));
    }

    public function test_admin_can_play_the_video_on_the_dispute_page(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);
        $this->upload($deal)->assertOk();
        $disputeId = $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'Cracked'])
            ->json('data.dispute.id');

        $this->actingAs(User::factory()->admin()->create(), 'web'); // Filament uses the web session guard
        $videoUrl = route('admin.private.deal-file', ['type' => 'unboxing-videos', 'id' => $deal->shipment->id]);

        $this->get("/admin/disputes/{$disputeId}")->assertOk()->assertSee('Unboxing video (buyer)')->assertSee($videoUrl, false);
        $this->get("/admin/transactions/{$deal->id}")->assertOk()->assertSee($videoUrl, false);
        $this->get($videoUrl)->assertOk();
    }

    public function test_non_admin_cannot_open_the_admin_video_link(): void
    {
        $deal = $this->giveUnboxingVideo($this->shippedDeal());

        $this->actingAs($deal->seller)
            ->get(route('admin.private.deal-file', ['type' => 'unboxing-videos', 'id' => $deal->shipment->id]))
            ->assertForbidden();
    }

    public function test_reminder_tells_the_buyer_to_record_the_video_first(): void
    {
        $deal = $this->shippedDeal(['inspection_days' => 3]);
        $this->travelTo(now()->addDays(2)->addHours(12));

        $this->artisan('deals:process-deadlines')->assertExitCode(0);

        $this->assertDatabaseHas('inbox_messages', ['user_id' => $deal->buyer_id, 'title' => 'Inspection ends in 24 hours']);
        $this->assertStringStartsWith('Record the unboxing video, then confirm',
            InboxMessage::where('user_id', $deal->buyer_id)->value('body'));
    }
}

<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Contracts\PushSender;
use App\Filament\Resources\UserReports\Pages\ViewUserReport;
use App\Models\Deal;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Fakes\FakePaymentGateway;
use Tests\Fakes\FakePushSender;
use Tests\TestCase;

/** #1 deadline reminders, #2 report a user, #3 PDF receipt, #4 tracking link */
class RemindersReportsReceiptsTest extends TestCase
{
    use RefreshDatabase;

    private FakePushSender $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->push = new FakePushSender;
        $this->app->instance(PushSender::class, $this->push);
        $this->app->instance(PaymentGateway::class, new FakePaymentGateway);
    }

    private function withPhones(Deal $deal): Deal
    {
        $deal->seller->deviceTokens()->create(['token' => 'seller-phone']);
        $deal->buyer->deviceTokens()->create(['token' => 'buyer-phone']);

        return $deal;
    }

    // ---------- #1 Reminders ----------

    public function test_seller_is_reminded_once_a_day_before_the_ship_deadline(): void
    {
        $deal = $this->withPhones(Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['paid_at' => now()]));

        $this->travel(3)->days(); // 2 days left: too early
        $this->artisan('deals:process-deadlines')->expectsOutputToContain('Reminders sent: 0');

        $this->travel(25)->hours(); // 3 days + 25 h = ~23 h before the 5-day deadline
        $this->artisan('deals:process-deadlines')->expectsOutputToContain('Reminders sent: 1');
        $this->assertSame(['Ship within 24 hours'], $this->push->titlesFor('seller-phone'));

        $this->travel(2)->hours();
        $this->artisan('deals:process-deadlines')->expectsOutputToContain('Reminders sent: 0'); // only once
        $this->assertNotNull($deal->fresh()->ship_reminder_sent_at);
    }

    public function test_buyer_is_reminded_before_the_inspection_period_ends(): void
    {
        $this->withPhones(Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now(), 'inspection_days' => 3]));

        $this->travel(50)->hours(); // 22 h before the 3-day inspection period ends
        $this->artisan('deals:process-deadlines');

        $this->assertSame(['Inspection ends in 24 hours'], $this->push->titlesFor('buyer-phone'));
        $this->assertStringContainsString('released to the seller', $this->push->sent[0]['body']);
    }

    public function test_no_reminder_after_the_seller_shipped(): void
    {
        $deal = $this->withPhones(Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['paid_at' => now()]));
        Sanctum::actingAs($deal->seller);
        $this->post("/api/deals/{$deal->id}/ship", ['courier' => 'J&T', 'tracking_number' => 'JT1', 'proof_photo' => UploadedFile::fake()->image('p.jpg')], ['Accept' => 'application/json']);
        $this->push->sent = [];

        $this->travel(98)->hours(); // would be inside the ship-reminder window if not shipped
        $this->artisan('deals:process-deadlines');

        // (The deal may be auto-released meanwhile; that is fine. There must be no SHIP reminder.)
        $this->assertNotContains('Ship within 24 hours', $this->push->titlesFor('seller-phone'));
        $this->assertNull($deal->fresh()->ship_reminder_sent_at);
    }

    // ---------- #2 Report a user ----------

    public function test_party_reports_the_other_user_with_photos(): void
    {
        Storage::fake('local');
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        Sanctum::actingAs($deal->buyer);

        $this->post("/api/users/{$deal->seller_id}/report", [
            'reason' => 'fake_item', 'description' => 'The watch is a replica.', 'deal_id' => $deal->id,
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $report = UserReport::first();
        $this->assertSame($deal->seller_id, $report->reported_user_id);
        $this->assertSame('open', $report->status);
        $this->assertCount(2, $report->photos);
        Storage::disk('local')->assertExists($report->photos->pluck('path')->all());
    }

    public function test_report_rules(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $stranger = User::factory()->verified()->create();
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $stranger->id, 'seller_id' => $stranger->id]);
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/users/{$deal->buyer_id}/report", ['reason' => 'other', 'description' => 'me'])->assertForbidden(); // myself
        $this->postJson("/api/users/{$stranger->id}/report", ['reason' => 'scam', 'description' => 'x'])->assertForbidden();   // no shared deal
        $this->postJson("/api/users/{$deal->seller_id}/report", ['reason' => 'nonsense'])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'description']);

        $this->postJson("/api/users/{$deal->seller_id}/report", ['reason' => 'abusive', 'description' => 'Rude messages'])->assertCreated();
        $this->postJson("/api/users/{$deal->seller_id}/report", ['reason' => 'abusive', 'description' => 'Again'])
            ->assertStatus(409)->assertJsonPath('error_code', 'ALREADY_REPORTED');
    }

    public function test_admin_resolves_report_by_suspending_and_reporter_is_told(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $deal->buyer->deviceTokens()->create(['token' => 'buyer-phone']);
        $report = UserReport::create(['reporter_id' => $deal->buyer_id, 'reported_user_id' => $deal->seller_id, 'reason' => 'scam', 'description' => 'Never shipped']);
        $this->actingAs(User::factory()->admin()->create());

        $this->get("/admin/reports/{$report->id}")->assertOk()->assertSee('Never shipped');
        Livewire::test(ViewUserReport::class, ['record' => $report->id])
            ->callAction('resolve', data: ['outcome' => 'suspended', 'note' => 'Confirmed with the Stripe records'])
            ->assertHasNoActionErrors();

        $this->assertSame('suspended', $deal->seller->fresh()->account_status);
        $this->assertSame('resolved', $report->fresh()->status);
        $this->assertDatabaseHas('moderation_actions', ['user_id' => $deal->seller_id, 'action' => 'suspend']);
        $this->assertSame(['Your report was reviewed'], $this->push->titlesFor('buyer-phone'));
    }

    public function test_admin_can_dismiss_a_report_without_action(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $report = UserReport::create(['reporter_id' => $deal->buyer_id, 'reported_user_id' => $deal->seller_id, 'reason' => 'other', 'description' => 'x']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ViewUserReport::class, ['record' => $report->id])
            ->callAction('resolve', data: ['outcome' => 'no_action', 'note' => 'No evidence'])
            ->assertHasNoActionErrors();

        $this->assertSame('active', $deal->seller->fresh()->account_status);
        $this->assertSame('no_action', $report->fresh()->outcome);
    }

    // ---------- #3 Receipt ----------

    public function test_finished_deal_has_a_downloadable_pdf_receipt(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['stripe_payment_intent_id' => 'pi_123']);
        $deal->events()->create(['from_status' => 'SHIPPED', 'to_status' => 'COMPLETED', 'note' => 'Buyer confirmed']);
        Sanctum::actingAs($deal->buyer);

        $url = $this->getJson("/api/deals/{$deal->id}")->json('data.receipt_url');
        $this->assertNotNull($url);

        $response = $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString("TrustBridge-receipt-{$deal->code}.pdf", $response->headers->get('content-disposition'));
        $this->get(strtok($url, '?'))->assertForbidden(); // signed link only
    }

    public function test_unfinished_deal_has_no_receipt(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()]);
        Sanctum::actingAs($deal->buyer);

        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.receipt_url', null);
    }

    // ---------- #4 Tracking link ----------

    public function test_shipment_has_a_tracking_link(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()]);
        $deal->shipment()->create(['courier' => 'Pos Laju', 'tracking_number' => 'EP123456789MY', 'shipped_at' => now()]);
        Sanctum::actingAs($deal->buyer);

        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.shipment.tracking_url', 'https://t.17track.net/en#nums=EP123456789MY');
    }
}

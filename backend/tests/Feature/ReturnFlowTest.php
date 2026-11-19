<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Filament\Resources\Disputes\Pages\ViewDispute;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Services\DisputeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/**
 * "Refund after return": a buyer who claims a genuine item is fake must send it back before being refunded,
 * so they cannot keep both the item and the money.
 *   DISPUTED -> RETURN_REQUESTED -> RETURN_SHIPPED -> REFUNDED (seller confirms / automatic)
 *   RETURN_REQUESTED -> COMPLETED (not sent back in time)   RETURN_SHIPPED -> DISPUTED (seller: problem)
 */
class ReturnFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create(); // super admin: may move money
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    private function disputedDeal(): Deal
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create([
            'shipped_at' => now()->subDay(), 'stripe_payment_intent_id' => 'pi_return', 'price' => 1200,
        ]);
        $deal->shipment()->create(['courier' => 'J&T', 'tracking_number' => 'JT1', 'serial_number' => 'SN-ORIGINAL-1', 'shipped_at' => $deal->shipped_at]);
        $deal->dispute()->create(['raised_by' => $deal->buyer_id, 'reason' => 'fake', 'description' => 'It is fake.', 'status' => 'open']);

        return $deal->fresh();
    }

    private function decideRefundAfterReturn(Deal $deal): Deal
    {
        app(DisputeService::class)->resolve($deal->dispute, $this->admin, Dispute::DECISION_REFUND_AFTER_RETURN, 'Send it back; refunded when it arrives.');

        return $deal->fresh();
    }

    private function sendBack(Deal $deal)
    {
        Sanctum::actingAs($deal->buyer);

        return $this->post("/api/deals/{$deal->id}/return", [
            'courier' => 'Pos Laju', 'tracking_number' => 'EP999MY', 'proof_photo' => UploadedFile::fake()->image('parcel.jpg'),
        ], ['Accept' => 'application/json']);
    }

    // ---------- Admin decision ----------

    public function test_refund_after_return_keeps_the_money_held_and_asks_the_buyer_to_send_it_back(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());

        $this->assertSame(Deal::STATUS_RETURN_REQUESTED, $deal->status);
        $this->assertSame([], $this->gateway->refundCalls); // nobody refunded yet
        $this->assertSame('refund_after_return', $deal->dispute->decision);
        $this->assertContains(Deal::STATUS_RETURN_REQUESTED, Deal::HELD_STATUSES);

        Sanctum::actingAs($deal->buyer);
        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.status', 'RETURN_REQUESTED')
            ->assertJsonPath('data.available_actions', ['return'])
            ->assertJsonPath('data.return_due_at', $deal->dispute->decided_at->copy()->addDays(5)->toJSON());
        Sanctum::actingAs($deal->seller);
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.available_actions', []);
    }

    public function test_reviewer_cannot_decide_a_refund_after_return(): void
    {
        $deal = $this->disputedDeal();
        $this->expectException(BusinessRuleException::class);
        app(DisputeService::class)->resolve($deal->dispute, User::factory()->reviewer()->create(), Dispute::DECISION_REFUND_AFTER_RETURN, 'x');
    }

    public function test_admin_page_offers_refund_after_return_and_shows_the_returning_tab(): void
    {
        $deal = $this->disputedDeal();
        $this->actingAs($this->admin);

        Livewire::test(ViewDispute::class, ['record' => $deal->dispute->id])
            ->assertActionVisible('refund_after_return')
            ->callAction('refund_after_return', data: ['reason' => 'Send it back first.'])
            ->assertHasNoActionErrors();
        $this->assertSame(Deal::STATUS_RETURN_REQUESTED, $deal->fresh()->status);

        Livewire::test(ListDeals::class, ['activeTab' => 'returning'])->assertCanSeeTableRecords([$deal]);
    }

    public function test_after_a_return_round_the_admin_page_hides_a_second_return(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());
        $this->sendBack($deal)->assertOk();
        Sanctum::actingAs($deal->seller);
        $this->post("/api/deals/{$deal->id}/return/problem", ['description' => 'Wrong item.'], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($this->admin);
        Livewire::test(ViewDispute::class, ['record' => $deal->dispute->id])
            ->assertActionHidden('refund_after_return')
            ->assertActionVisible('refund')
            ->assertActionVisible('release')
            ->assertSee('Wrong item.');
    }

    // ---------- Buyer sends it back ----------

    public function test_buyer_sends_the_item_back(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());

        $this->sendBack($deal)->assertOk()
            ->assertJsonPath('data.status', 'RETURN_SHIPPED')
            ->assertJsonPath('data.dispute.return.courier', 'Pos Laju')
            ->assertJsonPath('data.dispute.return.tracking_number', 'EP999MY');

        $deal->refresh();
        Storage::disk('local')->assertExists($deal->dispute->return_proof_photo_path);
        $this->assertDatabaseHas('transaction_events', ['deal_id' => $deal->id, 'from_status' => 'RETURN_REQUESTED', 'to_status' => 'RETURN_SHIPPED']);

        Sanctum::actingAs($deal->seller);
        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.available_actions', ['confirm_return', 'return_problem'])
            ->assertJsonPath('data.return_check_ends_at', $deal->dispute->return_shipped_at->copy()->addDays(3)->toJSON());
    }

    public function test_only_the_buyer_can_send_it_back_and_only_in_time(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());

        Sanctum::actingAs($deal->seller);
        $this->post("/api/deals/{$deal->id}/return", [
            'courier' => 'J&T', 'tracking_number' => 'X1', 'proof_photo' => UploadedFile::fake()->image('p.jpg'),
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->travel(5)->days();
        $this->travel(1)->minutes();
        $this->sendBack($deal)->assertStatus(409)->assertJsonPath('error_code', 'RETURN_PERIOD_OVER');
    }

    // ---------- Seller checks it ----------

    public function test_seller_confirms_the_item_came_back_and_the_buyer_is_refunded(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());
        $this->sendBack($deal)->assertOk();

        Sanctum::actingAs($deal->seller);
        $this->postJson("/api/deals/{$deal->id}/return/received")->assertOk()->assertJsonPath('data.status', 'REFUNDED');

        $this->assertCount(1, $this->gateway->refundCalls);
        $this->assertSame($deal->idempotencyKey('refund'), $this->gateway->refundCalls[0]['idempotencyKey']); // core rule 7
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'actor_id' => $deal->seller_id, 'from_status' => 'RETURN_SHIPPED', 'to_status' => 'REFUNDED',
        ]);
    }

    public function test_buyer_cannot_confirm_the_return_for_the_seller(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());
        $this->sendBack($deal)->assertOk();

        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/deals/{$deal->id}/return/received")->assertForbidden();
        $this->assertSame([], $this->gateway->refundCalls);
    }

    public function test_seller_reports_a_problem_and_the_admin_decides_again(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());
        $this->sendBack($deal)->assertOk();

        Sanctum::actingAs($deal->seller);
        $this->post("/api/deals/{$deal->id}/return/problem", [
            'description' => 'A different watch came back: serial SN-COPY-9, I sent SN-ORIGINAL-1.',
            'evidence' => [UploadedFile::fake()->image('serial.jpg')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.status', 'DISPUTED');

        $dispute = $deal->fresh()->dispute;
        $this->assertSame('open', $dispute->status);         // back in the admin queue
        $this->assertNull($dispute->decision);
        $this->assertStringContainsString('SN-COPY-9', $dispute->return_problem);
        $this->assertSame(1, $dispute->evidence()->where('user_id', $deal->seller_id)->count());
        $this->assertSame([], $this->gateway->refundCalls);

        // Second round: no second return, only refund or release
        try {
            app(DisputeService::class)->resolve($dispute, $this->admin, Dispute::DECISION_REFUND_AFTER_RETURN, 'again');
            $this->fail('A second return must be refused');
        } catch (BusinessRuleException $e) {
            $this->assertSame('RETURN_ALREADY_DONE', $e->errorCode);
        }
        app(DisputeService::class)->resolve($dispute->fresh(), $this->admin, Dispute::DECISION_RELEASE, 'The buyer returned a copy.');
        $this->assertSame(Deal::STATUS_COMPLETED, $deal->fresh()->status);
        $this->assertTrue($deal->fresh()->isSellerPayoutPending());
    }

    // ---------- Deadlines (deals:process-deadlines) ----------

    public function test_not_sent_back_in_time_releases_the_money_to_the_seller(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());

        $this->travel(4)->days();
        $this->artisan('deals:process-deadlines')->assertExitCode(0);
        $this->assertSame(Deal::STATUS_RETURN_REQUESTED, $deal->fresh()->status); // still has a day

        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->artisan('deals:process-deadlines')->assertExitCode(0);

        $deal->refresh();
        $this->assertSame(Deal::STATUS_COMPLETED, $deal->status);
        $this->assertTrue($deal->isSellerPayoutPending());
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'actor_id' => null, 'from_status' => 'RETURN_REQUESTED', 'to_status' => 'COMPLETED',
            'note' => 'Released automatically: the buyer did not send the item back within 5 days',
        ]);
    }

    public function test_seller_who_does_not_check_in_time_means_the_buyer_is_refunded(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());
        $this->sendBack($deal)->assertOk();

        $this->travel(3)->days();
        $this->travel(1)->minutes();
        $this->artisan('deals:process-deadlines')->assertExitCode(0);

        $this->assertSame(Deal::STATUS_REFUNDED, $deal->fresh()->status);
        $this->assertCount(1, $this->gateway->refundCalls);
        $this->assertDatabaseHas('transaction_events', ['deal_id' => $deal->id, 'actor_id' => null, 'from_status' => 'RETURN_SHIPPED', 'to_status' => 'REFUNDED']);
    }

    public function test_reminders_24_hours_before_each_return_deadline_are_sent_once(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());

        $this->travel(4)->days();
        $this->travel(1)->hours();
        $this->artisan('deals:process-deadlines');
        $this->artisan('deals:process-deadlines'); // second run: no second reminder
        $this->assertSame(1, $deal->buyer->inboxMessages()->where('title', 'Send the item back within 24 hours')->count());
        $this->assertNotNull($deal->fresh()->dispute->return_reminder_sent_at);
    }

    public function test_seller_can_never_release_during_a_return(): void
    {
        $deal = $this->decideRefundAfterReturn($this->disputedDeal());

        Sanctum::actingAs($deal->seller);
        $this->postJson("/api/deals/{$deal->id}/confirm")->assertStatus(403);
        $this->assertSame(Deal::STATUS_RETURN_REQUESTED, $deal->fresh()->status);
    }
}

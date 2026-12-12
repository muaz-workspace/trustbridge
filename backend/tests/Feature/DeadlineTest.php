<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\Dispute;
use App\Services\PaymentService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/**
 * deals:process-deadlines
 *   - auto-release: SHIPPED + inspection period over + no dispute -> COMPLETED
 *   - dispatch deadline: FUNDS_HELD + not shipped within dispatch_days (5) -> REFUNDED
 */
class DeadlineTest extends TestCase
{
    use RefreshDatabase;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    private function shippedDeal(int $inspectionDays = 3): Deal
    {
        return Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create([
            'inspection_days' => $inspectionDays, 'paid_at' => now(), 'shipped_at' => now(),
            'stripe_payment_intent_id' => 'pi_1',
        ]);
    }

    private function paidDeal(): Deal
    {
        return Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create([
            'paid_at' => now(), 'stripe_payment_intent_id' => 'pi_paid',
        ]);
    }

    // ---------- Auto-release ----------

    public function test_released_automatically_after_the_inspection_period(): void
    {
        $deal = $this->shippedDeal(inspectionDays: 3);
        $this->travel(3)->days();
        $this->travel(1)->minutes();

        $this->artisan('deals:process-deadlines')
            ->expectsOutputToContain('Released (deadline passed): 1')
            ->assertExitCode(0);

        $deal->refresh();
        $this->assertSame('COMPLETED', $deal->status);
        $this->assertTrue($deal->isSellerPayoutPending());
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'actor_id' => null, 'from_status' => 'SHIPPED', 'to_status' => 'COMPLETED',
            'note' => 'Released automatically: the 3-day inspection period ended without a dispute',
        ]);
    }

    public function test_not_released_while_the_buyer_can_still_inspect(): void
    {
        $deal = $this->shippedDeal(inspectionDays: 3);
        $this->travel(2)->days();

        $this->artisan('deals:process-deadlines')->assertExitCode(0);

        $this->assertSame('SHIPPED', $deal->fresh()->status);
    }

    public function test_disputed_deal_is_never_auto_released(): void
    {
        $deal = $this->giveUnboxingVideo($this->shippedDeal());
        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'Cracked'])->assertOk();

        $this->travel(30)->days();
        $this->artisan('deals:process-deadlines')->assertExitCode(0);

        $this->assertSame('DISPUTED', $deal->fresh()->status);
    }

    /**
     * Race: the deadline run loaded this deal while it was SHIPPED, then the buyer's dispute (checked just
     * before the deadline) committed before autoRelease locked the row. The dispute must win.
     */
    public function test_auto_release_racing_a_dispute_does_not_release(): void
    {
        $deal = $this->shippedDeal();
        $this->travel(4)->days();
        $stale = Deal::find($deal->id); // what the deadline query returned
        Deal::whereKey($deal->id)->update(['status' => Deal::STATUS_DISPUTED]);
        Dispute::create(['deal_id' => $deal->id, 'raised_by' => $deal->buyer_id, 'reason' => 'damaged',
            'description' => 'Cracked screen', 'status' => Dispute::STATUS_OPEN]);

        try {
            app(PaymentService::class)->autoRelease($stale);
            $this->fail('A disputed deal must never be auto-released.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('INVALID_TRANSITION', $e->errorCode);
        }

        $this->assertSame('DISPUTED', $deal->fresh()->status);
        $this->assertSame(Dispute::STATUS_OPEN, $deal->fresh()->dispute->status);
        $this->assertDatabaseMissing('transaction_events', ['deal_id' => $deal->id, 'to_status' => 'COMPLETED']);
    }

    public function test_buyer_cannot_dispute_after_auto_release(): void
    {
        $deal = $this->shippedDeal();
        $this->travel(4)->days();
        $this->artisan('deals:process-deadlines');

        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'Too late'])
            ->assertStatus(409);
    }

    public function test_each_deal_uses_its_own_inspection_period(): void
    {
        $short = $this->shippedDeal(inspectionDays: 1);
        $long = $this->shippedDeal(inspectionDays: 7);
        $this->travel(2)->days();

        $this->artisan('deals:process-deadlines');

        $this->assertSame('COMPLETED', $short->fresh()->status);
        $this->assertSame('SHIPPED', $long->fresh()->status);
    }

    // ---------- Dispatch deadline ----------

    public function test_refunded_automatically_when_seller_does_not_ship_in_time(): void
    {
        $deal = $this->paidDeal();
        $this->travel(5)->days();
        $this->travel(1)->minutes();

        $this->artisan('deals:process-deadlines')
            ->expectsOutputToContain('Refunded (deadline passed): 1')
            ->assertExitCode(0);

        $deal->refresh();
        $this->assertSame('REFUNDED', $deal->status);
        $this->assertSame('re_test_1', $deal->stripe_refund_id);
        $this->assertSame($deal->idempotencyKey('refund'), $this->gateway->refundCalls[0]['idempotencyKey']);
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'actor_id' => null, 'to_status' => 'REFUNDED',
            'note' => 'Refunded automatically: the seller did not ship within 5 days of payment',
        ]);
    }

    public function test_not_refunded_before_the_dispatch_deadline(): void
    {
        $deal = $this->paidDeal();
        $this->travel(4)->days();

        $this->artisan('deals:process-deadlines');

        $this->assertSame('FUNDS_HELD', $deal->fresh()->status);
        $this->assertCount(0, $this->gateway->refundCalls);
    }

    public function test_dispatch_days_can_be_changed(): void
    {
        config(['trustbridge.dispatch_days' => 2]);
        $deal = $this->paidDeal();
        $this->travel(3)->days();

        $this->artisan('deals:process-deadlines');

        $this->assertSame('REFUNDED', $deal->fresh()->status);
    }

    public function test_shipped_deal_is_never_refunded_by_the_dispatch_rule(): void
    {
        $deal = $this->shippedDeal(inspectionDays: 14);
        $this->travel(10)->days(); // long past the 5 dispatch days, still inside inspection

        $this->artisan('deals:process-deadlines');

        $this->assertSame('SHIPPED', $deal->fresh()->status);
        $this->assertCount(0, $this->gateway->refundCalls);
    }

    public function test_stripe_failure_is_retried_next_run_and_does_not_block_other_deals(): void
    {
        $failing = $this->paidDeal();
        $shipped = $this->shippedDeal(inspectionDays: 1);
        $this->travel(6)->days();
        $this->gateway->failNextCall = true; // the first Stripe refund fails

        $this->artisan('deals:process-deadlines')
            ->expectsOutputToContain('Failed (will retry): 1')
            ->assertExitCode(1);
        $this->assertSame('FUNDS_HELD', $failing->fresh()->status);
        $this->assertSame('COMPLETED', $shipped->fresh()->status); // the other deal was still processed

        $this->artisan('deals:process-deadlines')->assertExitCode(0); // next run: Stripe is back
        $this->assertSame('REFUNDED', $failing->fresh()->status);
    }

    public function test_running_twice_does_nothing_the_second_time(): void
    {
        $deal = $this->paidDeal();
        $this->travel(6)->days();

        $this->artisan('deals:process-deadlines');
        $this->artisan('deals:process-deadlines')
            ->expectsOutputToContain('Refunded (deadline passed): 0');

        $this->assertCount(1, $this->gateway->refundCalls);
        $this->assertSame(1, $deal->events()->where('to_status', 'REFUNDED')->count());
    }

    // ---------- Shown in the app + scheduled ----------

    public function test_deal_json_shows_the_deadlines(): void
    {
        $paid = $this->paidDeal();
        Sanctum::actingAs($paid->seller);
        $this->getJson("/api/deals/{$paid->id}")
            ->assertJsonPath('data.ship_by', $paid->shipBy()->toJSON())
            ->assertJsonPath('data.auto_release_at', null);

        $shipped = $this->shippedDeal(inspectionDays: 3);
        Sanctum::actingAs($shipped->buyer);
        $this->getJson("/api/deals/{$shipped->id}")
            ->assertJsonPath('data.auto_release_at', $shipped->inspectionEndsAt()->toJSON())
            ->assertJsonPath('data.ship_by', null);
    }

    public function test_command_is_scheduled_every_15_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'deals:process-deadlines'));

        $this->assertNotNull($event, 'deals:process-deadlines is not scheduled');
        $this->assertSame('*/15 * * * *', $event->expression);
    }
}

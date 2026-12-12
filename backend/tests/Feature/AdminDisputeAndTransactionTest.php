<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Filament\Resources\Deals\Pages\ViewDeal;
use App\Filament\Resources\Disputes\Pages\ListDisputes;
use App\Filament\Resources\Disputes\Pages\ViewDispute;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Services\DisputeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/** Admin side of Step 6: resolve disputes, Transactions page, record seller payout. */
class AdminDisputeAndTransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private FakePaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    private function openDispute(): Dispute
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create([
            'shipped_at' => now(), 'stripe_payment_intent_id' => 'pi_test_1', 'price' => 800,
        ]);

        return $deal->dispute()->create([
            'raised_by' => $deal->buyer_id, 'reason' => 'damaged', 'description' => 'Cracked', 'status' => 'open',
        ]);
    }

    // ---------- DisputeService::resolve ----------

    public function test_admin_refunds_buyer(): void
    {
        $dispute = $this->openDispute();

        app(DisputeService::class)->resolve($dispute, $this->admin, 'refund', 'Photos show the lens was cracked.');

        $dispute->refresh();
        $this->assertSame('resolved', $dispute->status);
        $this->assertSame('refund', $dispute->decision);
        $this->assertSame($this->admin->id, $dispute->decided_by);
        $this->assertSame('REFUNDED', $dispute->deal->status);
        $this->assertSame('re_test_1', $dispute->deal->stripe_refund_id);
        $this->assertSame(80000, $this->gateway->refundCalls[0]['amountInCents']);
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $dispute->deal_id, 'actor_id' => $this->admin->id, 'from_status' => 'DISPUTED', 'to_status' => 'REFUNDED',
        ]);
    }

    public function test_admin_releases_to_seller(): void
    {
        $dispute = $this->openDispute();

        app(DisputeService::class)->resolve($dispute, $this->admin, 'release', 'Buyer evidence does not match the item.');

        $deal = $dispute->deal->fresh();
        $this->assertSame('COMPLETED', $deal->status);
        $this->assertTrue($deal->isSellerPayoutPending());
        $this->assertCount(0, $this->gateway->refundCalls);
    }

    public function test_failed_stripe_refund_keeps_dispute_open(): void
    {
        $dispute = $this->openDispute();
        $this->gateway->failNextCall = true;

        try {
            app(DisputeService::class)->resolve($dispute, $this->admin, 'refund', 'x');
            $this->fail('Expected the refund to fail.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('PAYMENT_PROVIDER_ERROR', $e->errorCode);
        }

        $this->assertSame('open', $dispute->fresh()->status);
        $this->assertNull($dispute->fresh()->decision);
        $this->assertSame('DISPUTED', $dispute->deal->fresh()->status);
    }

    public function test_dispute_cannot_be_resolved_twice(): void
    {
        $dispute = $this->openDispute();
        $service = app(DisputeService::class);
        $service->resolve($dispute, $this->admin, 'release', 'ok');

        $this->expectExceptionMessage('This dispute is already resolved.');
        $service->resolve($dispute, $this->admin, 'refund', 'changed my mind');
    }

    public function test_only_admin_resolves(): void
    {
        $dispute = $this->openDispute();

        $this->expectExceptionMessage('Only an admin or finance staff can resolve disputes.');
        app(DisputeService::class)->resolve($dispute, $dispute->deal->seller, 'release', 'I am the seller');
    }

    // ---------- Filament: Disputes ----------

    public function test_disputes_pages_render_for_admin(): void
    {
        $dispute = $this->openDispute();
        $this->actingAs($this->admin);

        $this->get('/admin/disputes')->assertOk();
        $this->get("/admin/disputes/{$dispute->id}")->assertOk()->assertSee('Cracked');
        Livewire::test(ListDisputes::class)->assertCanSeeTableRecords([$dispute]);
    }

    public function test_refund_and_release_offer_their_own_quick_reasons(): void
    {
        $dispute = $this->openDispute();
        $this->actingAs($this->admin);
        $refund = \App\Support\ReasonTemplates::DISPUTE_REFUND;
        $release = \App\Support\ReasonTemplates::DISPUTE_RELEASE;

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->mountAction('release')
            ->fillForm(['templates' => ['delivered_ok']])
            ->assertSchemaStateSet(['reason' => $release['delivered_ok'][1]]);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->mountAction('refund')
            ->fillForm(['templates' => ['damaged']])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('REFUNDED', $dispute->deal->fresh()->status);
        $this->assertSame($refund['damaged'][1], $dispute->fresh()->decision_reason);
    }

    public function test_admin_sees_and_searches_the_serial_number(): void
    {
        $dispute = $this->openDispute();
        $dispute->deal->shipment()->create(['courier' => 'J&T', 'tracking_number' => 'JT1', 'serial_number' => 'IMEI356789012345678', 'shipped_at' => now()]);
        $other = $this->openDispute();
        $this->actingAs($this->admin);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])->assertSee('IMEI356789012345678');
        Livewire::test(ListDisputes::class)->searchTable('IMEI356789')->assertCanSeeTableRecords([$dispute])->assertCanNotSeeTableRecords([$other]);
        Livewire::test(ListDeals::class)->searchTable('IMEI356789')->assertCanSeeTableRecords([$dispute->deal])->assertCanNotSeeTableRecords([$other->deal]);
    }

    public function test_admin_resolves_from_view_page_with_required_reason(): void
    {
        $dispute = $this->openDispute();
        $this->actingAs($this->admin);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->callAction('refund', data: ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);
        $this->assertSame('open', $dispute->fresh()->status);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->callAction('refund', data: ['reason' => 'Item damaged in transit.'])
            ->assertHasNoActionErrors();

        $this->assertSame('REFUNDED', $dispute->deal->fresh()->status);
        $this->assertSame('Item damaged in transit.', $dispute->fresh()->decision_reason);
    }

    public function test_decision_buttons_hidden_after_resolution(): void
    {
        $dispute = $this->openDispute();
        app(DisputeService::class)->resolve($dispute, $this->admin, 'release', 'ok');
        $this->actingAs($this->admin);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->assertActionHidden('refund')
            ->assertActionHidden('release');
    }

    public function test_non_admin_cannot_open_admin_pages(): void
    {
        $dispute = $this->openDispute();
        $this->actingAs($dispute->deal->buyer);

        $this->get('/admin/disputes')->assertForbidden();
        $this->get('/admin/transactions')->assertForbidden();
    }

    // ---------- Filament: Transactions ----------

    public function test_transactions_pages_render(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $deal->events()->create(['to_status' => 'COMPLETED', 'from_status' => 'SHIPPED', 'note' => 'Buyer confirmed']);
        $this->actingAs($this->admin);

        $this->get('/admin/transactions')->assertOk();
        $this->get("/admin/transactions/{$deal->id}")->assertOk()
            ->assertSee($deal->code)
            ->assertSee('Buyer confirmed')     // status history
            ->assertSee('112233445566');       // full account number, admin needs it to pay
        Livewire::test(ListDeals::class)
            ->assertCanSeeTableRecords([$deal])
            ->filterTable('payout_pending', true)
            ->assertCanSeeTableRecords([$deal]);
    }

    public function test_admin_records_seller_payout_from_view_page(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $this->actingAs($this->admin);

        Livewire::test(ViewDeal::class, ['record' => $deal->id])
            ->assertActionVisible('recordPayout')
            ->callAction('recordPayout', data: ['reference' => ''])
            ->assertHasActionErrors(['reference' => 'required']);

        Livewire::test(ViewDeal::class, ['record' => $deal->id])
            ->callAction('recordPayout', data: ['reference' => 'MBB-2026-001'])
            ->assertHasNoActionErrors();

        $this->assertSame('MBB-2026-001', $deal->fresh()->seller_payout_reference);
        Livewire::test(ViewDeal::class, ['record' => $deal->id])->assertActionHidden('recordPayout');
    }

    public function test_payout_button_hidden_until_completed(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create();
        $this->actingAs($this->admin);

        Livewire::test(ViewDeal::class, ['record' => $deal->id])->assertActionHidden('recordPayout');
    }

    // ---------- Admin private files ----------

    public function test_only_admin_can_open_deal_files(): void
    {
        Storage::fake('local');
        $dispute = $this->openDispute();
        $evidence = $dispute->evidence()->create([
            'user_id' => $dispute->deal->buyer_id,
            'path' => UploadedFile::fake()->image('e.jpg')->store('deals/x/dispute', 'local'),
        ]);
        $url = route('admin.private.deal-file', ['type' => 'dispute-evidence', 'id' => $evidence->id]);

        $this->get($url)->assertRedirect(route('filament.admin.auth.login'));
        $this->actingAs($dispute->deal->buyer)->get($url)->assertForbidden();
        $this->actingAs($this->admin)->get($url)->assertOk();
    }
}

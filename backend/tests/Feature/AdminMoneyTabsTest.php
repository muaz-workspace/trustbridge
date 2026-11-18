<?php

namespace Tests\Feature;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin > Transactions: tabs by where the money is, plus "Waiting for" and "Deadline". */
class AdminMoneyTabsTest extends TestCase
{
    use RefreshDatabase;

    private array $deals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfMinute());

        $this->deals = [
            'held' => Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['paid_at' => now()->subDays(4)]),       // ship by: 1 day left
            'shipped' => Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['paid_at' => now()->subDays(2), 'shipped_at' => now(), 'inspection_days' => 3]),
            'disputed' => Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create(),
            'payout' => Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['completed_at' => now()->subDays(3)]),
            'paid' => Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['completed_at' => now(), 'seller_paid_at' => now()]),
            'open' => Deal::factory()->create(['status' => Deal::STATUS_PENDING_ACCEPTANCE]),
            'refunded' => Deal::factory()->withBuyer(Deal::STATUS_REFUNDED)->create(),
        ];
        Dispute::create(['deal_id' => $this->deals['disputed']->id, 'raised_by' => $this->deals['disputed']->buyer_id, 'reason' => 'damaged', 'description' => 'x']);

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_each_tab_shows_only_its_deals(): void
    {
        $d = $this->deals;
        $expect = [
            'money_held' => ['held', 'shipped', 'disputed'],
            'to_ship' => ['held'],
            'to_confirm' => ['shipped'],
            'disputed' => ['disputed'],
            'payout' => ['payout'],
            'not_paid' => ['open'],
            'finished' => ['paid', 'refunded'],
        ];

        foreach ($expect as $tab => $keys) {
            $in = array_map(fn ($k) => $d[$k], $keys);
            $out = array_values(array_diff_key($d, array_flip($keys)));
            Livewire::withQueryParams(['tab' => $tab])->test(ListDeals::class)
                ->assertCanSeeTableRecords($in)
                ->assertCanNotSeeTableRecords($out);
        }
    }

    public function test_waiting_for_and_deadline(): void
    {
        $held = DealResource::moneyStep($this->deals['held']);
        $this->assertSame('Seller to ship', $held['waiting']);
        $this->assertStringStartsWith('Auto-refund in 1d', $held['deadline']);
        $this->assertSame('warning', $held['color']); // 24 hours = less than 3 days

        $shipped = DealResource::moneyStep($this->deals['shipped']);
        $this->assertSame('Buyer to confirm', $shipped['waiting']);
        $this->assertStringStartsWith('Auto-release in 3d', $shipped['deadline']);

        $payout = DealResource::moneyStep($this->deals['payout']);
        $this->assertSame('Admin bank transfer', $payout['waiting']);
        $this->assertSame('Waiting 3d', $payout['deadline']);
        $this->assertSame('danger', $payout['color']); // more than 2 days

        $this->assertSame('Admin decision', DealResource::moneyStep($this->deals['disputed'])['waiting']);
        $this->assertNull(DealResource::moneyStep($this->deals['paid'])['waiting']);

        $this->travel(2)->days();
        $this->assertSame('Auto-refund due now', DealResource::moneyStep($this->deals['held']->fresh())['deadline']);
    }

    public function test_page_shows_tabs_with_counts_and_dashboard_links_to_payout_tab(): void
    {
        $this->get('/admin/transactions?tab=payout')->assertOk()
            ->assertSee('Money held')->assertSee('Payout to send')->assertSee('Admin bank transfer');

        Livewire::test(\App\Filament\Widgets\NeedsAction::class)->assertSee('/admin/transactions?tab=payout', false); // dashboard Pay button
    }
}

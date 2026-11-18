<?php

namespace Tests\Feature;

use App\Filament\Widgets\DealOutcomesChart;
use App\Filament\Widgets\DealsPerWeekChart;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardChartsTest extends TestCase
{
    use RefreshDatabase;

    private function data(string $widget): array
    {
        $method = new \ReflectionMethod($widget, 'getData');

        return $method->invoke(new $widget);
    }

    public function test_outcomes_chart_groups_deals_by_result(): void
    {
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->count(3)->create();
        Deal::factory()->withBuyer(Deal::STATUS_REFUNDED)->create();
        Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create();
        Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->count(2)->create();
        Deal::factory()->create(); // PENDING_ACCEPTANCE

        $data = $this->data(DealOutcomesChart::class);

        $this->assertSame(['Completed', 'Refunded', 'Cancelled', 'Disputed', 'In progress'], $data['labels']);
        $this->assertSame([3, 1, 0, 1, 3], $data['datasets'][0]['data']);
    }

    public function test_weekly_chart_counts_created_and_completed_deals(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $deal->events()->create(['from_status' => 'SHIPPED', 'to_status' => 'COMPLETED']);
        Deal::factory()->create(['created_at' => now()->subWeeks(3)]);

        $data = $this->data(DealsPerWeekChart::class);

        $this->assertCount(8, $data['labels']);
        $this->assertSame(1, end($data['datasets'][0]['data']));  // created this week
        $this->assertSame(1, end($data['datasets'][1]['data']));  // completed this week
        $this->assertSame(2, array_sum($data['datasets'][0]['data']));
    }

    public function test_dashboard_shows_the_charts(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin')->assertOk();

        // Filament loads dashboard widgets lazily (after the page), so check they are registered...
        $widgets = \Filament\Facades\Filament::getPanel('admin')->getWidgets();
        $this->assertContains(DealsPerWeekChart::class, $widgets);
        $this->assertContains(DealOutcomesChart::class, $widgets);

        // ...and that each one renders with its title.
        Livewire::test(DealsPerWeekChart::class)->assertSee('Are deals being finished as fast as they start?');
        Livewire::test(DealOutcomesChart::class)->assertSee('How have deals ended?');
    }
}

<?php

namespace App\Filament\Widgets;

use App\Models\Deal;
use App\Models\TransactionEvent;
use Filament\Widgets\ChartWidget;

/** Dashboard: deals created vs completed per week, last 8 weeks. */
class DealsPerWeekChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Are deals being finished as fast as they start?';

    protected ?string $description = 'Deals created and completed each week, last 8 weeks';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    protected ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $labels = $created = $completed = [];

        for ($i = 7; $i >= 0; $i--) {
            $start = now()->startOfWeek()->subWeeks($i);
            $end = $start->copy()->endOfWeek();

            $labels[] = $start->format('j M');
            $created[] = Deal::whereBetween('created_at', [$start, $end])->count();
            // Completed = moved to COMPLETED in that week (buyer confirm, admin release or auto-release)
            $completed[] = TransactionEvent::where('to_status', Deal::STATUS_COMPLETED)->whereBetween('created_at', [$start, $end])->count();
        }

        return [
            'labels' => $labels,
            'datasets' => [
                ['label' => 'Created', 'data' => $created, 'borderColor' => '#3B5BA9', 'backgroundColor' => '#3B5BA933'],
                ['label' => 'Completed', 'data' => $completed, 'borderColor' => '#15803D', 'backgroundColor' => '#15803D33'],
            ],
        ];
    }

    protected function getOptions(): array
    {
        return ['scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }
}

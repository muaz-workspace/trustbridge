<?php

namespace App\Filament\Widgets;

use App\Models\Deal;
use Filament\Widgets\ChartWidget;

/** Dashboard: how deals end (and how many are still running or disputed). */
class DealOutcomesChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'How have deals ended?';

    protected ?string $description = 'Every deal so far, by result';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    protected ?string $maxHeight = '260px';

    private const GROUPS = [
        'Completed' => ['statuses' => [Deal::STATUS_COMPLETED], 'color' => '#15803D'],
        'Refunded' => ['statuses' => [Deal::STATUS_REFUNDED], 'color' => '#B45309'],
        'Cancelled' => ['statuses' => [Deal::STATUS_CANCELLED], 'color' => '#94A0B8'],
        'Disputed' => ['statuses' => [Deal::STATUS_DISPUTED, Deal::STATUS_RETURN_REQUESTED, Deal::STATUS_RETURN_SHIPPED], 'color' => '#B91C1C'],
        'In progress' => ['statuses' => [
            Deal::STATUS_PENDING_ACCEPTANCE, Deal::STATUS_AWAITING_PAYMENT, Deal::STATUS_PAYMENT_PENDING,
            Deal::STATUS_FUNDS_HELD, Deal::STATUS_SHIPPED,
        ], 'color' => '#3B5BA9'],
    ];

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $counts = Deal::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'labels' => array_keys(self::GROUPS),
            'datasets' => [[
                'data' => array_map(
                    fn ($group) => collect($group['statuses'])->sum(fn ($s) => $counts[$s] ?? 0),
                    array_values(self::GROUPS),
                ),
                'backgroundColor' => array_column(self::GROUPS, 'color'),
            ]],
        ];
    }

    protected function getOptions(): array
    {
        return ['scales' => ['x' => ['display' => false], 'y' => ['display' => false]]];
    }
}

<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Filament\Resources\Deals\DealResource;
use Filament\Resources\Pages\ListRecords;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;
use App\Models\Deal;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListDeals extends ListRecords
{
    protected static string $resource = DealResource::class;

    /** Gradient header: where the money is right now. */
    public function getSubheading(): Htmlable
    {
        $held = Deal::whereIn('status', Deal::HELD_STATUSES);
        $payouts = Deal::where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at');

        return Hero::make('Every deal, its status history and where the money is.', stats: [
            Hero::stat(Hero::rm((clone $held)->sum('price')), (clone $held)->count().' held by Stripe'),
            Hero::stat(Hero::rm((clone $payouts)->sum('price')), (clone $payouts)->count().' payout(s) to send'),
            Hero::stat(Deal::where('status', Deal::STATUS_COMPLETED)->count(), 'Completed'),
            Hero::stat(Deal::count(), 'All deals'),
        ]);
    }

    /**
     * Tabs by where the money is, so admins can watch every deal still waiting for its money to move.
     * The key is in the URL (?tab=payout), so the dashboard can link straight to a tab.
     */
    public const TABS = [
        // key => [label, statuses, badge colour]
        'money_held' => ['Money held', Deal::HELD_STATUSES, 'info'],
        'to_ship' => ['Waiting to ship', [Deal::STATUS_FUNDS_HELD], 'info'],
        'to_confirm' => ['Waiting for buyer', [Deal::STATUS_SHIPPED], 'info'],
        'disputed' => ['Disputed', [Deal::STATUS_DISPUTED], 'danger'],
        'returning' => ['Item returning', [Deal::STATUS_RETURN_REQUESTED, Deal::STATUS_RETURN_SHIPPED], 'warning'],
    ];

    public function getTabs(): array
    {
        // Filament passes the table query by NAME: the parameter must be called $query.
        $count = fn (Builder $query) => (clone $query)->count() ?: null; // no badge when 0
        $payout = fn (Builder $query) => $query->where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at');
        $notPaid = fn (Builder $query) => $query->whereIn('status', [Deal::STATUS_PENDING_ACCEPTANCE, Deal::STATUS_AWAITING_PAYMENT, Deal::STATUS_PAYMENT_PENDING]);
        $finished = fn (Builder $query) => $query->where(fn ($q) => $q
            ->whereIn('status', [Deal::STATUS_REFUNDED, Deal::STATUS_CANCELLED])
            ->orWhere(fn ($q) => $q->where('status', Deal::STATUS_COMPLETED)->whereNotNull('seller_paid_at')));

        $tabs = ['all' => Tab::make('All')->badge(Deal::count())];

        foreach (self::TABS as $key => [$label, $statuses, $color]) {
            $tabs[$key] = Tab::make($label)
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $statuses))
                ->badge($count(Deal::whereIn('status', $statuses)))
                ->badgeColor($color);
        }

        $tabs['payout'] = Tab::make('Payout to send')->modifyQueryUsing($payout)
            ->badge($count($payout(Deal::query())))->badgeColor('warning');
        $tabs['not_paid'] = Tab::make('Not paid yet')->modifyQueryUsing($notPaid)
            ->badge($count($notPaid(Deal::query())))->badgeColor('gray');
        $tabs['finished'] = Tab::make('Finished')->modifyQueryUsing($finished)
            ->badge($count($finished(Deal::query())))->badgeColor('success');

        return $tabs;
    }
}

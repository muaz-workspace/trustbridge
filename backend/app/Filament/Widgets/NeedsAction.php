<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Disputes\DisputeResource;
use App\Filament\Resources\UserReports\UserReportResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Verifications\VerificationResource;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Models\UserReport;
use App\Models\Verification;
use Filament\Widgets\Widget;

/**
 * "Needs your action" (same as the app's Home): one row per kind of work waiting, with how many
 * and how long the oldest one has waited. Each admin only sees the rows their role can act on.
 */
class NeedsAction extends Widget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.needs-action';

    protected function getViewData(): array
    {
        return ['items' => $this->items()];
    }

    /** @return list<array{title: string, subtitle: string, count: int, oldest: ?string, icon: string, tone: string, button: string, url: string}> */
    public function items(): array
    {
        $admin = auth()->user();
        $items = [];

        $add = function (bool $allowed, $query, string $dateColumn, array $row) use (&$items) {
            if (! $allowed || ($count = (clone $query)->count()) === 0) {
                return;
            }
            $oldest = (clone $query)->min($dateColumn);
            $items[] = $row + ['count' => $count, 'oldest' => $oldest ? 'oldest '.\Illuminate\Support\Carbon::parse($oldest)->diffForHumans(short: true) : null];
        };

        $add($admin->can('review-verifications'), Verification::where('status', Verification::STATUS_PENDING), 'created_at', [
            'title' => 'Verifications to review', 'subtitle' => 'Check the IC photos and face video',
            'icon' => 'heroicon-o-identification', 'tone' => 'blue', 'button' => 'Review',
            'url' => VerificationResource::getUrl(),
        ]);
        $add(true, Dispute::where('status', Dispute::STATUS_OPEN), 'created_at', [
            'title' => 'Open disputes', 'subtitle' => $admin->can('move-money') ? 'Decide: refund the buyer or release to the seller' : 'Waiting for finance to decide',
            'icon' => 'heroicon-o-scale', 'tone' => 'red', 'button' => 'Decide',
            'url' => DisputeResource::getUrl(),
        ]);
        $add($admin->can('move-money'), Deal::where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at'), 'completed_at', [
            'title' => 'Seller payouts to send', 'subtitle' => AdminHero::rm(Deal::where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at')->sum('price')).' to transfer by bank',
            'icon' => 'heroicon-o-banknotes', 'tone' => 'amber', 'button' => 'Pay',
            'url' => DealResource::getUrl('index', ['tab' => 'payout']),
        ]);
        $add($admin->can('resolve-reports'), UserReport::where('status', UserReport::STATUS_OPEN), 'created_at', [
            'title' => 'Open reports', 'subtitle' => 'Users reported by other users',
            'icon' => 'heroicon-o-flag', 'tone' => 'red', 'button' => 'Check',
            'url' => UserReportResource::canViewAny() ? UserReportResource::getUrl() : UserResource::getUrl(),
        ]);
        $add($admin->can('moderate-users'), User::where('account_status', User::ACCOUNT_FLAGGED), 'updated_at', [
            'title' => 'Flagged users', 'subtitle' => User::where('account_status', User::ACCOUNT_SUSPENDED)->count().' suspended',
            'icon' => 'heroicon-o-exclamation-triangle', 'tone' => 'teal', 'button' => 'View',
            'url' => UserResource::getUrl(),
        ]);

        return $items;
    }
}

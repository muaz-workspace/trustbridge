<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Disputes\DisputeResource;
use App\Filament\Resources\UserReports\UserReportResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Verifications\VerificationResource;
use App\Filament\Support\Hero;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Models\UserReport;
use App\Models\Verification;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/**
 * The main part of the dashboard: one row per kind of work waiting, with how many and how long
 * the oldest one has waited. Longest wait first, so the top row is what to do next.
 * Each admin only sees the rows their role can act on.
 */
class NeedsAction extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    protected string $view = 'filament.widgets.needs-action';

    protected function getViewData(): array
    {
        return ['items' => $this->items()];
    }

    /** @return list<array{title: string, subtitle: string, count: int, oldest: ?string, oldest_at: ?Carbon, button: string, url: string}> */
    public function items(): array
    {
        $admin = auth()->user();
        $items = [];

        $add = function (bool $allowed, $query, string $dateColumn, array $row) use (&$items) {
            if (! $allowed || ($count = (clone $query)->count()) === 0) {
                return;
            }
            $oldestAt = ($min = (clone $query)->min($dateColumn)) ? Carbon::parse($min) : null;
            $items[] = $row + [
                'count' => $count,
                'oldest_at' => $oldestAt,
                'oldest' => $oldestAt?->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE),
            ];
        };

        $canMoveMoney = $admin->can('move-money');
        $payouts = Deal::where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at');

        $add($admin->can('review-verifications'), Verification::where('status', Verification::STATUS_PENDING), 'created_at', [
            'title' => 'Verifications to review', 'subtitle' => 'Check the IC photos and face video',
            'button' => 'Review', 'url' => VerificationResource::getUrl(),
        ]);
        $add(true, Dispute::where('status', Dispute::STATUS_OPEN)->whereNull('police_hold_at'), 'created_at', [
            'title' => 'Open disputes',
            'subtitle' => $canMoveMoney ? 'Refund the buyer or release to the seller' : 'Waiting for finance to decide',
            'button' => $canMoveMoney ? 'Decide' : 'View', 'url' => DisputeResource::getUrl(),
        ]);
        // On police hold: nothing to decide until the police results are in, so it is listed apart and counts how long it waits.
        $add($canMoveMoney, Dispute::where('status', Dispute::STATUS_OPEN)->whereNotNull('police_hold_at'), 'police_hold_at', [
            'title' => 'Waiting for police',
            'subtitle' => 'Disputes on police hold: decide once the police results are uploaded',
            'button' => 'View', 'url' => DisputeResource::getUrl(),
        ]);
        $add($admin->can('release-contact-details'), \App\Models\DetailRequest::where('status', 'pending'), 'created_at', [
            'title' => 'Detail requests', 'subtitle' => 'Users asking for the other party\'s name, phone or IC',
            'button' => 'Review', 'url' => \App\Filament\Resources\DetailRequests\DetailRequestResource::getUrl(),
        ]);
        $add($canMoveMoney, $payouts, 'completed_at', [
            'title' => 'Seller payouts to send',
            'subtitle' => Hero::rm((clone $payouts)->sum('price')).' to transfer by bank',
            'button' => 'Pay', 'url' => DealResource::getUrl('index', ['tab' => 'payout']),
        ]);
        $add($admin->can('resolve-reports'), UserReport::where('status', UserReport::STATUS_OPEN), 'created_at', [
            'title' => 'Open reports', 'subtitle' => 'Users reported by other users',
            'button' => 'Check', 'url' => UserReportResource::canViewAny() ? UserReportResource::getUrl() : UserResource::getUrl(),
        ]);
        $add($admin->can('moderate-users'), User::where('account_status', User::ACCOUNT_FLAGGED), 'updated_at', [
            'title' => 'Flagged users', 'subtitle' => 'Decide whether to unflag or suspend',
            'button' => 'View', 'url' => UserResource::getUrl(),
        ]);

        // Longest wait first
        usort($items, fn ($a, $b) => ($a['oldest_at']?->timestamp ?? PHP_INT_MAX) <=> ($b['oldest_at']?->timestamp ?? PHP_INT_MAX));

        return $items;
    }
}

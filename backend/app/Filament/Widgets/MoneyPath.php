<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Verifications\VerificationResource;
use App\Filament\Support\Hero;
use App\Models\Deal;
use App\Models\User;
use Filament\Widgets\Widget;

/**
 * Dashboard side panel: "where the money is", drawn as the escrow path a deal walks along
 * (not paid -> held by Stripe -> payout to send -> paid to seller, or refunded).
 * Every stage shows real counts and amounts and opens the matching Transactions tab.
 *
 * The reviewer has no money access, so they see the same path for users instead
 * (not verified -> waiting for IC check -> verified), plus rejected / flagged / suspended.
 *
 * Teal marks the "safe" part of the path (money held by Stripe, verified users): the app's own meaning
 * for teal (android ui/theme/Theme.kt: "teal = money is safe").
 */
class MoneyPath extends Widget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    protected string $view = 'filament.widgets.money-path';

    protected function getViewData(): array
    {
        return auth()->user()->admin_role === User::ADMIN_REVIEWER ? $this->userPath() : $this->moneyPath();
    }

    /** @return array{title: string, unit: string, asideTitle: string, before: list<array>, group: ?array, after: list<array>, aside: list<array>} */
    private function moneyPath(): array
    {
        $stage = function (string $label, $query, string $tab, string $state = 'todo', ?string $note = null): array {
            return [
                'label' => $label,
                'count' => (clone $query)->count(),
                'amount' => (float) (clone $query)->sum('price'),
                'url' => DealResource::getUrl('index', ['tab' => $tab]),
                'state' => $state,
                'note' => $note,
            ];
        };

        $held = Deal::whereIn('status', Deal::HELD_STATUSES);
        $paid = Deal::where('status', Deal::STATUS_COMPLETED)->whereNotNull('seller_paid_at');
        $paidThisMonth = (float) (clone $paid)->where('seller_paid_at', '>=', now()->startOfMonth())->sum('price');

        return [
            'title' => 'Where the money is',
            'unit' => 'deal',
            'asideTitle' => 'Money sent back',
            'before' => [
                $stage('Not paid yet', Deal::whereIn('status', [Deal::STATUS_PENDING_ACCEPTANCE, Deal::STATUS_AWAITING_PAYMENT, Deal::STATUS_PAYMENT_PENDING]), 'not_paid'),
            ],
            'group' => [
                'label' => 'Held by Stripe',
                'amount' => (float) (clone $held)->sum('price'),
                'url' => DealResource::getUrl('index', ['tab' => 'money_held']),
                'stages' => [
                    $stage('Waiting to ship', Deal::where('status', Deal::STATUS_FUNDS_HELD), 'to_ship', 'held'),
                    $stage('Waiting for buyer', Deal::where('status', Deal::STATUS_SHIPPED), 'to_confirm', 'held'),
                    $stage('Disputed', Deal::where('status', Deal::STATUS_DISPUTED), 'disputed', 'problem'),
                    $stage('Item returning', Deal::whereIn('status', [Deal::STATUS_RETURN_REQUESTED, Deal::STATUS_RETURN_SHIPPED]), 'returning', 'held'),
                ],
            ],
            'after' => [
                $stage('Payout to send', Deal::where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at'), 'payout', 'action'),
                $stage('Paid to seller', $paid, 'finished', 'done', Hero::rm($paidThisMonth).' this month'),
            ],
            'aside' => [
                $stage('Refunded to buyer', Deal::where('status', Deal::STATUS_REFUNDED), 'finished', 'stopped'),
            ],
        ];
    }

    /** Reviewer: the same path, for users. No money. */
    private function userPath(): array
    {
        $users = fn () => User::where('role', User::ROLE_USER);
        $byVerification = fn (string $status) => UserResource::getUrl('index', ['filters' => ['role' => ['value' => User::ROLE_USER], 'verification_status' => ['value' => $status]]]);
        $byAccount = fn (string $status) => UserResource::getUrl('index', ['filters' => ['role' => ['value' => User::ROLE_USER], 'account_status' => ['value' => $status]]]);
        $stage = fn (string $label, int $count, string $url, string $state = 'todo') => compact('label', 'count', 'url', 'state') + ['amount' => null, 'note' => null];

        return [
            'title' => 'Where users are',
            'unit' => 'user',
            'asideTitle' => 'Stopped or under watch',
            'before' => [
                $stage('Not verified', $users()->where('verification_status', User::VERIFICATION_UNVERIFIED)->count(), $byVerification(User::VERIFICATION_UNVERIFIED)),
                $stage('Waiting for IC check', $users()->where('verification_status', User::VERIFICATION_PENDING)->count(), VerificationResource::getUrl(), 'action'),
            ],
            'group' => null,
            'after' => [
                $stage('Verified', $users()->where('verification_status', User::VERIFICATION_VERIFIED)->count(), $byVerification(User::VERIFICATION_VERIFIED), 'held'),
            ],
            'aside' => [
                $stage('Rejected', $users()->where('verification_status', User::VERIFICATION_REJECTED)->count(), $byVerification(User::VERIFICATION_REJECTED), 'stopped'),
                $stage('Flagged', $users()->where('account_status', User::ACCOUNT_FLAGGED)->count(), $byAccount(User::ACCOUNT_FLAGGED), 'problem'),
                $stage('Suspended', $users()->where('account_status', User::ACCOUNT_SUSPENDED)->count(), $byAccount(User::ACCOUNT_SUSPENDED), 'stopped'),
            ],
        ];
    }
}

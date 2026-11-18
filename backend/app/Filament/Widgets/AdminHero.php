<?php

namespace App\Filament\Widgets;

use App\Filament\Support\RoleTheme;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Models\UserReport;
use App\Models\Verification;
use Filament\Widgets\Widget;

/**
 * Gradient header at the top of the dashboard (like the app's Home header):
 * greeting, the admin's role, and the numbers for that role's job (see statsFor).
 */
class AdminHero extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.admin-hero';

    /** Money is held by Stripe in these states (paid, not yet refunded or released). */
    public const HELD_STATUSES = [Deal::STATUS_FUNDS_HELD, Deal::STATUS_SHIPPED, Deal::STATUS_DISPUTED];

    protected function getViewData(): array
    {
        $admin = auth()->user();
        $hour = (int) now('Asia/Kuala_Lumpur')->format('G');
        $theme = RoleTheme::current();

        return [
            'greeting' => $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'),
            'name' => $admin->name,
            'role' => User::ADMIN_ROLES[$admin->admin_role] ?? 'Admin',
            'icon' => $theme['icon'],
            'job' => $theme['job'],
            'stats' => $this->statsFor($admin->admin_role),
        ];
    }

    /** Each role sees the numbers for its own job (the reviewer never sees money). */
    private function statsFor(?string $role): array
    {
        $held = Deal::whereIn('status', self::HELD_STATUSES);
        $payouts = Deal::where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at');
        $verifiedUsers = (string) User::where('role', User::ROLE_USER)->where('verification_status', User::VERIFICATION_VERIFIED)->count();

        $moneyHeld = ['value' => self::rm((clone $held)->sum('price')), 'label' => (clone $held)->count().' deal(s) held by Stripe'];
        $toPay = ['value' => self::rm((clone $payouts)->sum('price')), 'label' => (clone $payouts)->count().' seller payout(s) to send'];

        if ($role === User::ADMIN_REVIEWER) {
            return [
                ['value' => (string) Verification::where('status', Verification::STATUS_PENDING)->count(), 'label' => 'IC checks waiting'],
                ['value' => (string) UserReport::where('status', UserReport::STATUS_OPEN)->count(), 'label' => 'Open user reports'],
                ['value' => (string) User::where('account_status', User::ACCOUNT_FLAGGED)->count(), 'label' => 'Flagged users'],
                ['value' => $verifiedUsers, 'label' => 'Verified users'],
            ];
        }

        if ($role === User::ADMIN_FINANCE) {
            $paidOut = Deal::where('status', Deal::STATUS_COMPLETED)->whereNotNull('seller_paid_at')
                ->where('seller_paid_at', '>=', now()->startOfMonth());

            return [
                $moneyHeld,
                $toPay,
                ['value' => (string) Dispute::where('status', Dispute::STATUS_OPEN)->count(), 'label' => 'Disputes to decide'],
                ['value' => self::rm((clone $paidOut)->sum('price')), 'label' => 'Paid to sellers this month'],
            ];
        }

        return [
            $moneyHeld,
            $toPay,
            ['value' => (string) Deal::where('status', Deal::STATUS_COMPLETED)->count(), 'label' => 'Completed deals'],
            ['value' => $verifiedUsers, 'label' => 'Verified users'],
        ];
    }

    public static function rm(float|string|null $amount): string
    {
        return 'RM'.number_format((float) $amount, 2);
    }
}

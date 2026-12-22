<?php

namespace App\Filament\Resources\Deals;

use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Filament\Resources\Deals\Pages\ViewDeal;
use App\Filament\Resources\Deals\Schemas\DealInfolist;
use App\Filament\Resources\Deals\Tables\DealsTable;
use App\Filament\Support\ReadOnlyResource;
use App\Http\Controllers\Admin\PrivateFileController;
use App\Models\Deal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Admin page W4: Transactions (all deals).
 * Read-only: deal status only changes through DealStateMachine. The one admin action here is
 * "Record seller payout" after the admin has paid the seller by bank transfer.
 */
class DealResource extends Resource
{
    use ReadOnlyResource; // no create / edit / delete forms: changes go through the page actions

    protected static ?string $model = Deal::class;

    protected static ?string $navigationLabel = 'Transactions';

    protected static ?string $modelLabel = 'transaction';

    protected static ?string $slug = 'transactions'; // URL: /admin/transactions

    protected static ?string $recordTitleAttribute = 'code';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Money'; // menu section (order: AdminPanelProvider::navigationGroups)


    protected static ?int $navigationSort = 2;

    /** Badge = seller payouts the admin still has to make. */
    public static function getNavigationBadge(): ?string
    {
        $pending = Deal::where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Seller payouts pending';
    }

    /** One colour per deal status, used by every admin page. */
    /**
     * For the Transactions list: who the money is waiting for, and the automatic deadline.
     *   FUNDS_HELD -> seller must ship by ship_by, else auto-refund
     *   SHIPPED    -> buyer can confirm or dispute until the inspection ends, then auto-release
     *   DISPUTED   -> an admin decides (no automatic deadline)
     *   COMPLETED, seller not paid -> admin bank transfer (shows how long it has waited)
     *
     * @return array{waiting: ?string, deadline: ?string, at: ?\Illuminate\Support\Carbon, color: string}
     */
    public static function moneyStep(Deal $deal): array
    {
        $until = function (?\Illuminate\Support\Carbon $at, string $what): array {
            if (! $at) {
                return [null, 'gray'];
            }
            if ($at->isPast()) {
                return ["{$what} due now", 'danger']; // the scheduler runs every 15 minutes
            }
            $hours = now()->diffInHours($at);

            return ["{$what} in ".now()->diffForHumans($at, syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE, short: true, parts: 2),
                $hours < 24 ? 'danger' : ($hours < 72 ? 'warning' : 'gray')];
        };

        [$waiting, $at, $what] = match (true) {
            $deal->status === Deal::STATUS_FUNDS_HELD => ['Seller to ship', $deal->shipBy(), 'Auto-refund'],
            $deal->status === Deal::STATUS_SHIPPED => ['Buyer to confirm', $deal->inspectionEndsAt(), 'Auto-release'],
            $deal->status === Deal::STATUS_DISPUTED => ['Admin decision', null, null],
            $deal->status === Deal::STATUS_RETURN_REQUESTED => ['Buyer to send it back', $deal->returnDueAt(), 'Auto-release'],
            $deal->status === Deal::STATUS_RETURN_SHIPPED => ['Seller to check the return', $deal->returnCheckEndsAt(), 'Auto-refund'],
            $deal->isSellerPayoutPending() => ['Admin bank transfer', null, null],
            $deal->status === Deal::STATUS_AWAITING_PAYMENT => ['Buyer to pay', null, null],
            $deal->status === Deal::STATUS_PAYMENT_PENDING => ['Stripe to confirm', null, null],
            $deal->status === Deal::STATUS_PENDING_ACCEPTANCE => ['Other party to join', null, null],
            default => [null, null, null],
        };

        if ($what) {
            [$deadline, $color] = $until($at, $what);

            return ['waiting' => $waiting, 'deadline' => $deadline, 'at' => $at, 'color' => $color];
        }

        // Payout and dispute have no automatic deadline: show how long it has been waiting instead.
        $since = match (true) {
            $deal->status === Deal::STATUS_DISPUTED => $deal->dispute?->created_at,
            $deal->isSellerPayoutPending() => $deal->completed_at,
            default => null,
        };

        return [
            'waiting' => $waiting,
            'deadline' => $since ? 'Waiting '.$since->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE, short: true) : null,
            'at' => $since,
            'color' => $since && $since->diffInHours(now()) >= 48 ? 'danger' : 'warning',
        ];
    }

    /** "FUNDS_HELD" -> "Funds held": how a deal status is written on every admin badge. */
    public static function statusLabel(?string $status): ?string
    {
        return $status === null ? null : ucfirst(strtolower(str_replace('_', ' ', $status)));
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            Deal::STATUS_PENDING_ACCEPTANCE, Deal::STATUS_AWAITING_PAYMENT => 'gray',
            Deal::STATUS_PAYMENT_PENDING, Deal::STATUS_SHIPPED => 'info',
            Deal::STATUS_FUNDS_HELD => 'primary',
            Deal::STATUS_DISPUTED => 'danger',
            Deal::STATUS_RETURN_REQUESTED, Deal::STATUS_RETURN_SHIPPED => 'warning',
            Deal::STATUS_COMPLETED => 'success',
            Deal::STATUS_REFUNDED, Deal::STATUS_CANCELLED => 'warning',
            default => 'gray',
        };
    }

    /**
     * Admin-only URL for a deal file (see Admin\PrivateFileController), or null when the logged-in
     * staff member's role may not open that kind of file, so the page shows no link instead of a broken one.
     */
    public static function fileUrl(string $type, int $id): ?string
    {
        if (! PrivateFileController::canOpen(auth()->user(), $type)) {
            return null;
        }

        return route('admin.private.deal-file', ['type' => $type, 'id' => $id]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DealInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DealsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeals::route('/'),
            'view' => ViewDeal::route('/{record}'),
        ];
    }
}

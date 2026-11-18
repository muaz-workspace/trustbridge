<?php

namespace App\Filament\Resources\Verifications;

use App\Filament\Resources\Verifications\Pages\ListVerifications;
use App\Filament\Resources\Verifications\Pages\ViewVerification;
use App\Filament\Resources\Verifications\Schemas\VerificationInfolist;
use App\Filament\Resources\Verifications\Tables\VerificationsTable;
use App\Models\Verification;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin page W3: Verifications queue.
 * Admins can only LIST and VIEW requests, then Approve or Reject on the view page.
 * There is no create / edit / delete: verification data comes only from the app.
 */
class VerificationResource extends Resource
{
    protected static ?string $model = Verification::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?int $navigationSort = 1;

    public static function infolist(Schema $schema): Schema
    {
        return VerificationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VerificationsTable::configure($table);
    }

    /** Red number in the sidebar = how many requests are waiting. */
    public static function getNavigationBadge(): ?string
    {
        $pending = Verification::where('status', Verification::STATUS_PENDING)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** Who may open this page at all (see the Gates in AppServiceProvider). */
    public static function canViewAny(): bool
    {
        return auth()->user()?->can('review-verifications') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVerifications::route('/'),
            'view' => ViewVerification::route('/{record}'),
        ];
    }
}

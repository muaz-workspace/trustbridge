<?php

namespace App\Filament\Resources\UserReports;

use App\Filament\Resources\UserReports\Pages\ListUserReports;
use App\Filament\Resources\UserReports\Pages\ViewUserReport;
use App\Filament\Resources\UserReports\Schemas\UserReportInfolist;
use App\Filament\Resources\UserReports\Tables\UserReportsTable;
use App\Models\UserReport;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Admin: reports users made about other users. Resolve with no action, flag or suspend. */
class UserReportResource extends Resource
{
    protected static ?string $model = UserReport::class;

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $modelLabel = 'report';

    protected static ?string $slug = 'reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        $open = UserReport::where('status', UserReport::STATUS_OPEN)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function infolist(Schema $schema): Schema
    {
        return UserReportInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UserReportsTable::configure($table);
    }

    /** Who may open this page at all (see the Gates in AppServiceProvider). */
    public static function canViewAny(): bool
    {
        return auth()->user()?->can('resolve-reports') ?? false;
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
            'index' => ListUserReports::route('/'),
            'view' => ViewUserReport::route('/{record}'),
        ];
    }
}

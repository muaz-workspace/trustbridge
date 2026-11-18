<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\Schemas\UserInfolist;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin page W6: Users. Read-only profile + moderation (flag / suspend / unflag / unsuspend
 * with reason) and the full moderation history. Accounts are never edited or deleted here.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    public static function accountStatusColor(string $status): string
    {
        return match ($status) {
            User::ACCOUNT_ACTIVE => 'success',
            User::ACCOUNT_FLAGGED => 'warning',
            User::ACCOUNT_SUSPENDED => 'danger',
            default => 'gray',
        };
    }

    public static function verificationColor(string $status): string
    {
        return match ($status) {
            User::VERIFICATION_VERIFIED => 'success',
            User::VERIFICATION_PENDING => 'warning',
            User::VERIFICATION_REJECTED => 'danger',
            default => 'gray',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return UserInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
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
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
        ];
    }
}

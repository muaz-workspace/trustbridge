<?php

namespace App\Filament\Resources\IcAccessLogs;

use App\Filament\Resources\IcAccessLogs\Pages\ListIcAccessLogs;
use App\Filament\Resources\Users\UserResource;
use App\Models\IcAccessLog;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin: who looked at whose IC data, and when (written by IcAccessLogger).
 * Super admin only, and read-only: nobody can edit or delete a row, so the log can be trusted.
 */
class IcAccessLogResource extends Resource
{
    protected static ?string $model = IcAccessLog::class;

    protected static ?string $navigationLabel = 'IC access log';

    protected static ?string $modelLabel = 'IC access';

    protected static ?string $pluralModelLabel = 'IC access log';

    protected static ?string $slug = 'ic-access-log';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEye;

    protected static ?int $navigationSort = 6;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['admin', 'subject']))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('admin.name')->label('Admin')->placeholder('(staff account removed)')->searchable()
                    ->description(fn (IcAccessLog $r) => $r->admin ? (User::ADMIN_ROLES[$r->admin->admin_role] ?? null) : null),
                TextColumn::make('action')->label('What they saw')
                    ->formatStateUsing(fn (string $state) => IcAccessLog::ACTIONS[$state] ?? $state),
                TextColumn::make('subject.name')->label('Whose IC')->searchable()
                    ->state(fn (IcAccessLog $r) => $r->subject?->name ?? "Former user #{$r->subject_user_id} (removed)")
                    ->url(fn (IcAccessLog $r) => $r->subject ? UserResource::getUrl('view', ['record' => $r->subject]) : null),
                TextColumn::make('ip_address')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('admin_id')->label('Admin')
                    ->options(fn () => User::where('role', User::ROLE_ADMIN)->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('action')->options(IcAccessLog::ACTIONS),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('manage-admins') ?? false; // super admin only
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
        return ['index' => ListIcAccessLogs::route('/')];
    }
}

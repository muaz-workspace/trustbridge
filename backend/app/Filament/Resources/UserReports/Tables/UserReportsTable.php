<?php

namespace App\Filament\Resources\UserReports\Tables;

use App\Models\UserReport;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UserReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reportedUser.name')->label('Reported user')->searchable(),
                TextColumn::make('reportedUser.account_status')->label('Account')->badge()
                    ->color(fn (string $state) => match ($state) { 'suspended' => 'danger', 'flagged' => 'warning', default => 'success' }),
                TextColumn::make('reason')->badge()->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state)),
                TextColumn::make('reporter.name')->label('Reported by'),
                TextColumn::make('deal.code')->label('Deal')->placeholder('-'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'open' ? 'danger' : 'success'),
                TextColumn::make('outcome')->badge()->placeholder('-')->formatStateUsing(fn (?string $state) => $state ? str_replace('_', ' ', $state) : null),
                TextColumn::make('created_at')->label('Reported')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([UserReport::STATUS_OPEN => 'Open', UserReport::STATUS_RESOLVED => 'Resolved'])
                    ->default(UserReport::STATUS_OPEN),
            ])
            ->recordActions([ViewAction::make()->label('Review')]);
    }
}

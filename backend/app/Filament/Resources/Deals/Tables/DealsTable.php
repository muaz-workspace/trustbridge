<?php

namespace App\Filament\Resources\Deals\Tables;

use App\Filament\Resources\Deals\DealResource;
use App\Models\Deal;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DealsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['seller', 'buyer', 'dispute'])) // one query each, not one per row
            ->columns([
                TextColumn::make('code')->searchable()->copyable()->weight('bold'),
                TextColumn::make('title')->searchable()->limit(22),
                TextColumn::make('seller.name')->label('Seller')->placeholder('(open)')->searchable(),
                TextColumn::make('buyer.name')->label('Buyer')->placeholder('(open)')->searchable(),
                TextColumn::make('price')->money('MYR')->sortable(),
                TextColumn::make('shipment.serial_number')->label('Serial / IMEI')->searchable()->placeholder('-')->toggleable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (?string $state) => DealResource::statusLabel($state))->color(fn (string $state) => DealResource::statusColor($state)),
                TextColumn::make('seller_payout')
                    ->label('Seller payout')
                    ->badge()
                    ->state(fn (Deal $record) => match (true) {
                        $record->status !== Deal::STATUS_COMPLETED => null,
                        $record->seller_paid_at === null => 'Pending',
                        default => 'Paid',
                    })
                    ->color(fn (?string $state) => $state === 'Pending' ? 'warning' : 'success')
                    ->placeholder('-'),
                // What the money is waiting for, and when the system moves it automatically (DealResource::moneyStep)
                TextColumn::make('waiting_for')->label('Waiting for')
                    ->state(fn (Deal $record) => DealResource::moneyStep($record)['waiting'])
                    ->placeholder('-'),
                TextColumn::make('deadline')->label('Deadline')
                    ->badge()
                    ->state(fn (Deal $record) => DealResource::moneyStep($record)['deadline'])
                    ->color(fn (Deal $record) => DealResource::moneyStep($record)['color'])
                    ->tooltip(fn (Deal $record) => DealResource::moneyStep($record)['at']?->timezone('Asia/Kuala_Lumpur')->format('j M Y, g:i A'))
                    ->placeholder('-'),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true), // column picker shows it
            ])
            ->filters([
                SelectFilter::make('status')
                    ->multiple()
                    ->options(array_combine(Deal::STATUSES, Deal::STATUSES)),
                Filter::make('payout_pending')
                    ->label('Seller payout pending')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at')),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

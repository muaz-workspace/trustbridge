<?php

namespace App\Filament\Resources\Disputes\Tables;

use App\Models\Dispute;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DisputesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('deal.code')->label('Deal')->searchable()->weight('bold'),
                TextColumn::make('deal.title')->label('Item')->limit(30),
                TextColumn::make('raiser.name')->label('Buyer'),
                TextColumn::make('deal.seller.name')->label('Seller'),
                TextColumn::make('deal.price')->label('Amount')->money('MYR'),
                TextColumn::make('deal.shipment.serial_number')->label('Serial / IMEI')->searchable()->placeholder('-')->toggleable(),
                TextColumn::make('reason')->badge()->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state)),
                TextColumn::make('seller_response')
                    ->label('Seller replied')
                    ->state(fn (Dispute $record) => $record->seller_response ? 'Yes' : 'No')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Yes' ? 'success' : 'gray'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'open' ? 'danger' : 'success'),
                TextColumn::make('decision')->badge()->placeholder('-')->formatStateUsing(fn (?string $state) => $state ? ucfirst(str_replace('_', ' ', $state)) : null),
                TextColumn::make('created_at')->label('Raised')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([Dispute::STATUS_OPEN => 'Open', Dispute::STATUS_RESOLVED => 'Resolved'])
                    ->default(Dispute::STATUS_OPEN),
            ])
            ->recordActions([
                ViewAction::make()->label('Review'),
            ]);
    }
}

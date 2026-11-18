<?php

namespace App\Filament\Resources\Verifications\Tables;

use App\Models\Verification;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class VerificationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('user.email')->label('Account')->searchable(),
                TextColumn::make('full_name')->searchable(),
                // Masked in the list; the full number is on the review page (which is logged in ic_access_logs).
                // Search needs the FULL IC number: it is matched by hash because the column is encrypted.
                TextColumn::make('ic_number')->label('IC number')
                    ->formatStateUsing(fn (Verification $record) => $record->maskedIcNumber())
                    ->searchable(query: fn ($query, string $search) => $query->whereIcNumber($search)),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        Verification::STATUS_PENDING => 'warning',
                        Verification::STATUS_APPROVED => 'success',
                        Verification::STATUS_REJECTED => 'danger',
                    }),
                TextColumn::make('created_at')->label('Submitted')->dateTime()->sortable(),
                TextColumn::make('reviewer.name')->label('Reviewed by')->placeholder('-'),
                TextColumn::make('reviewed_at')->dateTime()->placeholder('-')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        Verification::STATUS_PENDING => 'Pending',
                        Verification::STATUS_APPROVED => 'Approved',
                        Verification::STATUS_REJECTED => 'Rejected',
                    ])
                    ->default(Verification::STATUS_PENDING), // open the queue on pending requests
            ])
            ->recordActions([
                // Approve / Reject are only on the view page, so the admin must look at the documents first.
                ViewAction::make()->label('Review'),
            ]);
    }
}

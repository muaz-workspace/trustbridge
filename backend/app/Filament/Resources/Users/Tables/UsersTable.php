<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount(['dealsAsSeller', 'dealsAsBuyer']))
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('phone')
                    ->formatStateUsing(fn (?string $state) => \App\Support\Phone::pretty($state))
                    // "0123456789" or "+60 12-345 6789" both find +60123456789
                    ->searchable(query: fn ($query, string $search) => $query->orWhere('phone', 'like', '%'.\App\Support\Phone::searchDigits($search).'%'))
                    ->toggleable(isToggledHiddenByDefault: true),
                // IC number from the latest verification: only for staff allowed to see IC data (not finance)
                // Masked here; search needs the FULL IC number (matched by hash, see Verification::icHash).
                TextColumn::make('latestVerification.ic_number')->label('IC number')->placeholder('-')
                    ->formatStateUsing(fn (User $record) => $record->latestVerification?->maskedIcNumber())
                    ->searchable(query: fn ($query, string $search) => $query->whereHas('verifications', fn ($v) => $v->whereIcNumber($search)))
                    ->visible(fn () => auth()->user()?->can('review-verifications')),
                TextColumn::make('role')->badge()->color(fn (string $state) => $state === 'admin' ? 'primary' : 'gray')
                    ->formatStateUsing(fn (string $state, User $record) => $state === 'admin' ? (User::ADMIN_ROLES[$record->admin_role] ?? 'Admin') : 'User'),
                TextColumn::make('verification_status')->label('Verification')->badge()
                    ->color(fn (string $state) => UserResource::verificationColor($state)),
                TextColumn::make('account_status')->label('Account')->badge()
                    ->formatStateUsing(fn (string $state, User $record) => $record->isDeleted() ? 'deleted' : $state)
                    ->color(fn (string $state, User $record) => $record->isDeleted() ? 'gray' : UserResource::accountStatusColor($state)),
                TextColumn::make('deals_as_seller_count')->label('Selling')->alignCenter(),
                TextColumn::make('deals_as_buyer_count')->label('Buying')->alignCenter(),
                TextColumn::make('created_at')->label('Joined')->date()->sortable(),
            ])
            ->filters([
                SelectFilter::make('account_status')->label('Account')->options([
                    User::ACCOUNT_ACTIVE => 'Active',
                    User::ACCOUNT_FLAGGED => 'Flagged',
                    User::ACCOUNT_SUSPENDED => 'Suspended',
                ]),
                SelectFilter::make('verification_status')->label('Verification')->options([
                    User::VERIFICATION_UNVERIFIED => 'Unverified',
                    User::VERIFICATION_PENDING => 'Pending',
                    User::VERIFICATION_VERIFIED => 'Verified',
                    User::VERIFICATION_REJECTED => 'Rejected',
                ]),
                // App users vs staff (the dashboard "Where users are" links use role = user, so the counts match)
                SelectFilter::make('role')->label('Type')->options([
                    User::ROLE_USER => 'App users',
                    User::ROLE_ADMIN => 'Staff',
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

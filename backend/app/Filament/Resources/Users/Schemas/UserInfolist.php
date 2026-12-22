<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Disputes\DisputeResource;
use App\Filament\Resources\UserReports\UserReportResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Verifications\VerificationResource;
use App\Models\Deal;
use App\Models\User;
use App\Models\Verification;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;

/**
 * Admin page W6: everything about one user, in tabs.
 *
 * Least privilege (AppServiceProvider gates):
 *  - "Identity (IC)" tab: only staff who can 'review-verifications' (super, reviewer). Finance never sees it,
 *    and the IC files themselves are checked again in PrivateFileController.
 *  - Full bank account number: only staff who can 'move-money' (super, finance), because they pay the seller.
 *    Everyone else sees it masked.
 */
class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $canSeeIc = fn () => auth()->user()?->can('review-verifications') ?? false;
        $canSeeBank = fn () => auth()->user()?->can('move-money') ?? false;
        $icFile = fn (string $file) => fn (User $record) => $record->latestVerification
            ? route('admin.private.verification', [$record->latestVerification, $file])
            : null;

        return $schema
            ->columns(1)
            ->components([
                Tabs::make('User details')
                    ->persistTabInQueryString()
                    ->tabs([
                        // ---------------------------------------------------------------- Overview
                        Tab::make('Overview')
                            ->icon('heroicon-o-user')
                            ->columns(2)
                            ->schema([
                                Section::make('Profile')
                                    ->columns(2)
                                    ->schema([
                                        ImageEntry::make('avatar')
                                            ->label('Profile photo')
                                            ->state(fn (User $record) => $record->avatarUrl())
                                            ->circular()
                                            ->imageHeight(72)
                                            ->placeholder('No photo')
                                            ->columnSpanFull(),
                                        TextEntry::make('id')->label('User ID'),
                                        TextEntry::make('name'),
                                        TextEntry::make('email')->copyable(),
                                        TextEntry::make('phone')->placeholder('-')->copyable()->formatStateUsing(fn (?string $state) => \App\Support\Phone::pretty($state)),
                                        TextEntry::make('location_area')->label('Area (shared by user)')->placeholder('Not shared')
                                            ->helperText(fn (User $record) => $record->location_updated_at ? 'Updated '.$record->location_updated_at->diffForHumans() : null),
                                        TextEntry::make('role')->badge()
                                            ->formatStateUsing(fn (string $state, User $record) => $state === 'admin' ? (User::ADMIN_ROLES[$record->admin_role] ?? 'Admin') : 'User'),
                                        TextEntry::make('created_at')->label('Joined')->dateTime(),
                                        TextEntry::make('updated_at')->label('Profile last changed')->since(),
                                    ]),

                                Section::make('Status')
                                    ->columns(2)
                                    ->schema([
                                        TextEntry::make('verification_status')->label('Verification')->badge()
                                            ->color(fn (string $state) => UserResource::verificationColor($state)),
                                        TextEntry::make('account_status')->label('Account')->badge()
                                            ->formatStateUsing(fn (string $state, User $record) => $record->isDeleted() ? 'deleted' : $state)
                                            ->color(fn (string $state, User $record) => $record->isDeleted() ? 'gray' : UserResource::accountStatusColor($state)),
                                        TextEntry::make('account_deleted_at')
                                            ->label('Deleted')
                                            ->dateTime()
                                            ->visible(fn (User $record) => $record->isDeleted())
                                            ->helperText(fn (User $record) => \App\Models\AccountDeletion::where('former_user_id', $record->id)->latest()->first()?->reason),
                                        TextEntry::make('rating')
                                            ->label('Rating')
                                            ->state(function (User $record) {
                                                $r = $record->ratingSummary();

                                                return $r['count'] > 0 ? "★ {$r['average']} from {$r['count']} review(s)" : 'No reviews yet';
                                            }),
                                        TextEntry::make('deals')
                                            ->label('Deals')
                                            ->state(fn (User $record) => sprintf(
                                                '%d as seller · %d as buyer',
                                                $record->dealsAsSeller()->count(),
                                                $record->dealsAsBuyer()->count(),
                                            )),
                                        TextEntry::make('open_reports')
                                            ->label('Open reports against this user')
                                            ->state(fn (User $record) => $record->reportsReceived()->where('status', 'open')->count())
                                            ->badge()
                                            ->color(fn (int $state) => $state > 0 ? 'danger' : 'gray'),
                                    ]),

                                Section::make('Money')
                                    ->description('Totals in MYR.')
                                    ->columns(3)
                                    ->columnSpanFull()
                                    ->schema([
                                        TextEntry::make('money_bought')
                                            ->label('Bought (completed)')
                                            ->state(fn (User $record) => $record->dealsAsBuyer()->where('status', Deal::STATUS_COMPLETED)->sum('price'))
                                            ->money('MYR'),
                                        TextEntry::make('money_sold')
                                            ->label('Sold (completed)')
                                            ->state(fn (User $record) => $record->dealsAsSeller()->where('status', Deal::STATUS_COMPLETED)->sum('price'))
                                            ->money('MYR'),
                                        TextEntry::make('money_held')
                                            ->label('Held by TrustBridge now')
                                            ->helperText('Deals paid but not finished (funds held, shipped, disputed, item returning).')
                                            ->state(fn (User $record) => $record->allDeals()
                                                ->whereIn('status', Deal::HELD_STATUSES)
                                                ->sum('price'))
                                            ->money('MYR'),
                                    ]),
                            ]),

                        // ---------------------------------------------------------------- Identity (IC)
                        Tab::make('Identity (IC)')
                            ->icon('heroicon-o-identification')
                            ->visible($canSeeIc)
                            ->schema([
                                Text::make('This user has not submitted IC verification yet.')
                                    ->visible(fn (User $record) => $record->latestVerification === null),

                                Section::make('Latest IC submission')
                                    ->description('Personal data (PDPA): view only when needed for a review, dispute or report.')
                                    ->columns(2)
                                    ->visible(fn (User $record) => $record->latestVerification !== null)
                                    ->schema([
                                        TextEntry::make('latestVerification.full_name')->label('Full name (as on IC)')->copyable(),
                                        TextEntry::make('latestVerification.ic_number')->label('IC number')->copyable()
                                            ->fontFamily(\Filament\Support\Enums\FontFamily::Mono),
                                        TextEntry::make('latestVerification.status')->label('Submission status')->badge()
                                            ->color(fn (string $state) => match ($state) {
                                                Verification::STATUS_PENDING => 'warning',
                                                Verification::STATUS_APPROVED => 'success',
                                                default => 'danger',
                                            })
                                            ->url(fn (User $record) => VerificationResource::getUrl('view', ['record' => $record->latestVerification])),
                                        TextEntry::make('latestVerification.created_at')->label('Submitted')->dateTime(),
                                        TextEntry::make('latestVerification.reviewer.name')->label('Reviewed by')->placeholder('Not reviewed yet'),
                                        TextEntry::make('latestVerification.reviewed_at')->label('Reviewed at')->dateTime()->placeholder('-'),
                                        TextEntry::make('latestVerification.reject_reason')->label('Reject reason')->placeholder('-')->columnSpanFull(),
                                        TextEntry::make('latestVerification.liveness_challenge')->label('Liveness challenge')->columnSpanFull(),

                                        ImageEntry::make('ic_front')->label('IC front')
                                            ->state($icFile('ic-front'))->imageHeight(220)
                                            ->url($icFile('ic-front'), shouldOpenInNewTab: true),
                                        ImageEntry::make('ic_back')->label('IC back')
                                            ->state($icFile('ic-back'))->imageHeight(220)
                                            ->url($icFile('ic-back'), shouldOpenInNewTab: true),
                                        ViewEntry::make('face_video')
                                            ->label('Face video')
                                            ->view('filament.verification-video')
                                            ->state($icFile('face-video'))
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('All IC submissions')
                                    ->description('A rejected user can submit again; every attempt is kept.')
                                    ->collapsible()
                                    ->schema([
                                        RepeatableEntry::make('verifications')
                                            ->hiddenLabel()
                                            ->placeholder('No submissions.')
                                            ->table([
                                                TableColumn::make('Submitted'),
                                                TableColumn::make('Name on IC'),
                                                TableColumn::make('IC number'),
                                                TableColumn::make('Status'),
                                                TableColumn::make('Reviewed by'),
                                            ])
                                            ->schema([
                                                TextEntry::make('created_at')->dateTime()
                                                    ->url(fn (Verification $record) => VerificationResource::getUrl('view', ['record' => $record])),
                                                TextEntry::make('full_name'),
                                                TextEntry::make('ic_number'),
                                                TextEntry::make('status')->badge(),
                                                TextEntry::make('reviewer.name')->placeholder('-'),
                                            ]),
                                    ]),
                            ]),

                        // ---------------------------------------------------------------- Bank details
                        Tab::make('Bank details')
                            ->icon('heroicon-o-building-library')
                            ->schema([
                                Section::make('Seller payout account')
                                    ->description(fn () => $canSeeBank()
                                        ? 'Full account number shown because your role pays sellers. It is stored encrypted.'
                                        : 'Account number is masked: only Admins and Finance see the full number.')
                                    ->columns(3)
                                    ->schema([
                                        TextEntry::make('payout_bank_name')->label('Bank')->placeholder('Not added'),
                                        TextEntry::make('payout_account_holder')->label('Account holder')->placeholder('Not added'),
                                        TextEntry::make('payout_account')
                                            ->label('Account number')
                                            ->state(fn (User $record) => $canSeeBank()
                                                ? $record->payout_account_number
                                                : $record->maskedPayoutAccountNumber())
                                            ->placeholder('Not added')
                                            ->copyable($canSeeBank)
                                            ->fontFamily(\Filament\Support\Enums\FontFamily::Mono),
                                    ]),
                            ]),

                        // ---------------------------------------------------------------- Deals
                        Tab::make('Deals')
                            ->icon('heroicon-o-shopping-bag')
                            ->badge(fn (User $record) => $record->allDeals()->count() ?: null)
                            ->schema([
                                RepeatableEntry::make('all_deals')
                                    ->hiddenLabel()
                                    ->state(fn (User $record) => $record->allDeals()->get())
                                    ->placeholder('No deals yet.')
                                    ->table([
                                        TableColumn::make('Code'),
                                        TableColumn::make('Item'),
                                        TableColumn::make('Role'),
                                        TableColumn::make('Price'),
                                        TableColumn::make('Status'),
                                        TableColumn::make('Created'),
                                    ])
                                    ->schema([
                                        TextEntry::make('code')
                                            ->url(fn (Deal $record) => DealResource::getUrl('view', ['record' => $record])),
                                        TextEntry::make('title'),
                                        // $livewire = the View User page, so getRecord() is the user we are looking at
                                        TextEntry::make('user_role')
                                            ->state(fn (Deal $record, $livewire) => $record->buyer_id === $livewire->getRecord()->id ? 'Buyer' : 'Seller')
                                            ->badge()
                                            ->color(fn (string $state) => $state === 'Buyer' ? 'info' : 'gray'),
                                        TextEntry::make('price')->money('MYR'),
                                        TextEntry::make('status')->badge()->formatStateUsing(fn (?string $state) => DealResource::statusLabel($state))->color(fn (string $state) => DealResource::statusColor($state)),
                                        TextEntry::make('created_at')->date(),
                                    ]),
                            ]),

                        // ---------------------------------------------------------------- Reports
                        Tab::make('Reports')
                            ->icon('heroicon-o-exclamation-triangle')
                            ->badge(fn (User $record) => $record->reportsReceived()->where('status', 'open')->count() ?: null)
                            ->badgeColor('danger')
                            ->schema([
                                self::reportsSection('Reports about this user', 'reportsReceived', 'reporter.name', 'Reported by'),
                                self::reportsSection('Reports this user made', 'reportsFiled', 'reportedUser.name', 'About'),
                            ]),

                        // ---------------------------------------------------------------- Reviews
                        Tab::make('Reviews')
                            ->icon('heroicon-o-star')
                            ->schema([
                                RepeatableEntry::make('reviewsReceived')
                                    ->hiddenLabel()
                                    ->placeholder('No reviews yet.')
                                    ->table([
                                        TableColumn::make('When'),
                                        TableColumn::make('Stars'),
                                        TableColumn::make('Comment'),
                                        TableColumn::make('From'),
                                        TableColumn::make('Deal'),
                                    ])
                                    ->schema([
                                        TextEntry::make('created_at')->date(),
                                        TextEntry::make('rating')->formatStateUsing(fn (int $state) => str_repeat('★', $state).str_repeat('☆', 5 - $state)),
                                        TextEntry::make('comment')->placeholder('-'),
                                        TextEntry::make('reviewer.name'),
                                        TextEntry::make('deal.code')
                                            ->url(fn ($record) => DealResource::getUrl('view', ['record' => $record->deal_id])),
                                    ]),
                            ]),

                        // ---------------------------------------------------------------- Moderation
                        Tab::make('Moderation')
                            ->icon('heroicon-o-shield-exclamation')
                            ->schema([
                                RepeatableEntry::make('moderationActions')
                                    ->hiddenLabel()
                                    ->placeholder('No moderation actions.')
                                    ->table([
                                        TableColumn::make('When'),
                                        TableColumn::make('Action'),
                                        TableColumn::make('Reason'),
                                        TableColumn::make('By'),
                                        TableColumn::make('Dispute'),
                                    ])
                                    ->schema([
                                        TextEntry::make('created_at')->dateTime(),
                                        TextEntry::make('action')->badge()->color(fn (string $state) => match ($state) {
                                            'flag' => 'warning',
                                            'suspend' => 'danger',
                                            default => 'success',
                                        }),
                                        TextEntry::make('reason'),
                                        TextEntry::make('admin.name'),
                                        TextEntry::make('dispute.deal.code')
                                            ->placeholder('-')
                                            ->url(fn ($record) => $record->dispute_id
                                                ? DisputeResource::getUrl('view', ['record' => $record->dispute_id])
                                                : null),
                                    ]),
                            ]),

                        // ---------------------------------------------------------------- Logins & devices
                        Tab::make('Logins & devices')
                            ->icon('heroicon-o-device-phone-mobile')
                            ->schema([
                                Section::make('Logged-in sessions (app tokens)')
                                    ->description('One row per login. Changing the password logs out the other devices.')
                                    ->schema([
                                        RepeatableEntry::make('tokens')
                                            ->hiddenLabel()
                                            ->state(fn (User $record) => $record->tokens()->latest()->get())
                                            ->placeholder('Not logged in on any device.')
                                            ->table([
                                                TableColumn::make('Device'),
                                                TableColumn::make('Logged in'),
                                                TableColumn::make('Last used'),
                                            ])
                                            ->schema([
                                                TextEntry::make('name'),
                                                TextEntry::make('created_at')->dateTime(),
                                                TextEntry::make('last_used_at')->since()->placeholder('Never'),
                                            ]),
                                    ]),
                                Section::make('Push notification devices')
                                    ->schema([
                                        RepeatableEntry::make('deviceTokens')
                                            ->hiddenLabel()
                                            ->placeholder('No devices registered.')
                                            ->table([
                                                TableColumn::make('Platform'),
                                                TableColumn::make('Registered'),
                                                TableColumn::make('Last updated'),
                                            ])
                                            ->schema([
                                                TextEntry::make('platform'),
                                                TextEntry::make('created_at')->dateTime(),
                                                TextEntry::make('updated_at')->since(),
                                            ]),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /** Table of user reports, each linking to its page on Reports (if the admin may open Reports). */
    private static function reportsSection(string $title, string $relation, string $otherPersonPath, string $otherPersonLabel): Section
    {
        return Section::make($title)
            ->schema([
                RepeatableEntry::make($relation)
                    ->hiddenLabel()
                    ->placeholder('None.')
                    ->table([
                        TableColumn::make('When'),
                        TableColumn::make($otherPersonLabel),
                        TableColumn::make('Reason'),
                        TableColumn::make('Status'),
                        TableColumn::make('Outcome'),
                    ])
                    ->schema([
                        TextEntry::make('created_at')->date()
                            ->url(fn ($record) => UserReportResource::canViewAny() ? UserReportResource::getUrl('view', ['record' => $record]) : null),
                        TextEntry::make($otherPersonPath),
                        TextEntry::make('reason')->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state)),
                        TextEntry::make('status')->badge()->color(fn (string $state) => $state === 'open' ? 'danger' : 'success'),
                        TextEntry::make('outcome')->placeholder('-')->formatStateUsing(fn (?string $state) => $state ? str_replace('_', ' ', $state) : null),
                    ]),
            ]);
    }
}

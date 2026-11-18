<?php

namespace App\Filament\Resources\UserReports\Schemas;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\UserReport;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserReportInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Report')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('reason')->badge()->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state)),
                        TextEntry::make('created_at')->label('Reported at')->dateTime(),
                        TextEntry::make('reporter.name')->label('Reported by')
                            ->url(fn (UserReport $record) => UserResource::getUrl('view', ['record' => $record->reporter_id])),
                        TextEntry::make('deal.code')->label('About deal')->placeholder('-')
                            ->url(fn (UserReport $record) => $record->deal_id ? DealResource::getUrl('view', ['record' => $record->deal_id]) : null),
                        TextEntry::make('description')->columnSpanFull(),
                        ImageEntry::make('photos')
                            ->label('Photos')
                            ->state(fn (UserReport $record) => $record->photos
                                ->map(fn ($p) => route('admin.private.deal-file', ['type' => 'report-photos', 'id' => $p->id]))->all())
                            ->imageHeight(140)
                            ->placeholder('No photos')
                            ->columnSpanFull(),
                    ]),

                Section::make('Reported user')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('reportedUser.name')->label('Name')
                            ->url(fn (UserReport $record) => UserResource::getUrl('view', ['record' => $record->reported_user_id])),
                        TextEntry::make('reportedUser.account_status')->label('Account')->badge(),
                        TextEntry::make('reportedUser.verification_status')->label('Verification')->badge(),
                        TextEntry::make('other_reports')
                            ->label('Reports about this user')
                            ->state(fn (UserReport $record) => UserReport::where('reported_user_id', $record->reported_user_id)->count().' in total'),
                    ]),

                Section::make('Decision')
                    ->columns(2)
                    ->columnSpanFull()
                    ->visible(fn (UserReport $record) => $record->status === UserReport::STATUS_RESOLVED)
                    ->schema([
                        TextEntry::make('outcome')->badge()->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state)),
                        TextEntry::make('resolver.name')->label('By'),
                        TextEntry::make('resolved_at')->dateTime(),
                        TextEntry::make('admin_note')->label('Note')->columnSpanFull(),
                    ]),
            ]);
    }
}

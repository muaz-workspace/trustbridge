<?php

namespace App\Filament\Resources\DetailRequests;

use App\Filament\Resources\DetailRequests\Pages\ListDetailRequests;
use App\Filament\Resources\DetailRequests\Pages\ViewDetailRequest;
use App\Filament\Resources\Deals\DealResource;
use App\Models\DetailRequest;
use App\Support\Phone;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin: users asking for the other party's details. Stage 1 (name + phone): super / reviewer.
 * Stage 2 (IC number + IC photo, needs a police report): super only. Approve or reject with a note.
 */
class DetailRequestResource extends Resource
{
    protected static ?string $model = DetailRequest::class;

    protected static ?string $navigationLabel = 'Detail requests';

    protected static ?string $modelLabel = 'detail request';

    protected static ?string $slug = 'detail-requests';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?int $navigationSort = 6;

    public static function getNavigationBadge(): ?string
    {
        $n = DetailRequest::where('status', DetailRequest::STATUS_PENDING)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('release-contact-details') ?? false;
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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'pending' => 'warning', 'approved' => 'success', default => 'gray',
                }),
                TextColumn::make('stage')->formatStateUsing(fn (int $state) => $state === 2 ? '2: IC number + photo' : '1: name + phone')->badge(),
                TextColumn::make('deal.code')->label('Deal')->searchable(),
                TextColumn::make('requester.name')->label('Asked by'),
                TextColumn::make('subject.name')->label('About'),
                TextColumn::make('reason')->limit(40),
                TextColumn::make('created_at')->label('Asked')->since()->sortable(),
            ])
            ->recordActions([ViewAction::make()->label('Review')]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Request')->columns(2)->schema([
                TextEntry::make('status')->badge(),
                TextEntry::make('stage')->formatStateUsing(fn (int $state) => $state === 2
                    ? 'Stage 2: IC number + IC front photo' : 'Stage 1: full name (as on IC) + phone'),
                TextEntry::make('requester.name')->label('Asked by'),
                TextEntry::make('subject.name')->label('Details about'),
                TextEntry::make('deal.code')->label('Deal')->url(fn (DetailRequest $r) => DealResource::getUrl('view', ['record' => $r->deal])),
                TextEntry::make('deal.status')->label('Deal status')->badge(),
                TextEntry::make('reason')->columnSpanFull(),
                TextEntry::make('police_report_number')->label('Police report no.')->placeholder('-'),
                TextEntry::make('police_report')->label('Police report file')->state(fn (DetailRequest $r) => $r->police_report_path ? 'Open file' : null)
                    ->url(fn (DetailRequest $r) => $r->police_report_path ? DealResource::fileUrl('detail-police', $r->id) : null, shouldOpenInNewTab: true)
                    ->placeholder('-'),
            ]),
            Section::make('What would be released')->schema([
                TextEntry::make('subject_phone')->label('Phone')->state(fn (DetailRequest $r) => Phone::pretty($r->subject->phone) ?? 'No phone'),
                TextEntry::make('released_note')->hiddenLabel()->state(fn (DetailRequest $r) => $r->stage === 2
                    ? 'Stage 2 also releases the IC number and IC front photo for 30 days. Check the police report first. This is logged in the IC access log.'
                    : 'Full name as on the verified IC and the phone number, shown to the requester for 30 days. The other party is told.'),
            ]),
            Section::make('Decision')->visible(fn (DetailRequest $r) => $r->status !== DetailRequest::STATUS_PENDING)->columns(2)->schema([
                TextEntry::make('decider.name')->label('Decided by'),
                TextEntry::make('decided_at')->dateTime(),
                TextEntry::make('expires_at')->label('Shown until')->dateTime()->placeholder('-'),
                TextEntry::make('admin_note')->label('Note to the requester')->columnSpanFull(),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDetailRequests::route('/'),
            'view' => ViewDetailRequest::route('/{record}'),
        ];
    }
}

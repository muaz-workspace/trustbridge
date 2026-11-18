<?php

namespace App\Filament\Resources\AuthorityRequests;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\AuthorityRequests\Pages\ListAuthorityRequests;
use App\Filament\Resources\Users\UserResource;
use App\Models\AuthorityRequest;
use App\Services\AuthorityDisclosureService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin: every official request from the police / a court, and how often its data was exported.
 * New requests are recorded from the user's page (button "Authority request"). Super admin only, read-only.
 */
class AuthorityRequestResource extends Resource
{
    protected static ?string $model = AuthorityRequest::class;

    protected static ?string $navigationLabel = 'Authority requests';

    protected static ?string $modelLabel = 'authority request';

    protected static ?string $slug = 'authority-requests';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?int $navigationSort = 7;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['subject', 'admin', 'deal']))
            ->columns([
                TextColumn::make('received_on')->label('Received')->date()->sortable(),
                TextColumn::make('subject.name')->label('User')
                    ->state(fn (AuthorityRequest $r) => $r->subject?->name ?? "Former user #{$r->subject_user_id} (removed)")
                    ->url(fn (AuthorityRequest $r) => $r->subject ? UserResource::getUrl('view', ['record' => $r->subject]) : null),
                TextColumn::make('agency')->formatStateUsing(fn (string $state) => AuthorityRequest::AGENCIES[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('report_number')->label('Report / order no.')->searchable()->copyable(),
                TextColumn::make('officer_name')->label('Officer')
                    ->description(fn (AuthorityRequest $r) => $r->officer_id),
                TextColumn::make('deal.code')->label('Deal')->placeholder('-'),
                TextColumn::make('admin.name')->label('Recorded by')->placeholder('-'),
                TextColumn::make('export_count')->label('Exports')->alignCenter()
                    ->description(fn (AuthorityRequest $r) => $r->last_exported_at?->diffForHumans(short: true)),
            ])
            ->recordActions([
                // Download again (e.g. the officer lost the file): counted and logged again
                Action::make('downloadAgain')
                    ->label('Download again')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->requiresConfirmation()
                    ->modalDescription('This export is recorded in the IC access log again.')
                    ->action(function (AuthorityRequest $record, AuthorityDisclosureService $disclosure) {
                        try {
                            $pdf = $disclosure->export($record, auth()->user());
                        } catch (BusinessRuleException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();

                            return null;
                        }

                        return response()->streamDownload(fn () => print($pdf), AuthorityDisclosureService::fileName($record), ['Content-Type' => 'application/pdf']);
                    }),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('disclose-to-authorities') ?? false;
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
        return ['index' => ListAuthorityRequests::route('/')];
    }
}

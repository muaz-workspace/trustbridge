<?php

namespace App\Filament\Resources\UserReports\Pages;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\UserReports\UserReportResource;
use App\Models\UserReport;
use App\Services\ReportService;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;

class ViewUserReport extends ViewRecord
{
    protected static string $resource = UserReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resolve')
                ->label('Resolve report')
                ->icon('heroicon-o-check-circle')
                ->visible(fn (UserReport $record) => $record->status === UserReport::STATUS_OPEN)
                ->schema([
                    Radio::make('outcome')
                        ->label('Action against the reported user')
                        ->options([
                            'no_action' => 'No action (report not confirmed)',
                            'flagged' => 'Flag (others see a warning on their deals)',
                            'suspended' => 'Suspend (cannot create, join or pay)',
                        ])
                        ->default('no_action')
                        ->required(),
                    Textarea::make('note')->label('Note (saved; flag/suspend reason in moderation history)')->required()->maxLength(1000),
                ])
                ->action(function (UserReport $record, array $data, ReportService $reports) {
                    try {
                        $reports->resolve($record, auth()->user(), $data['outcome'], $data['note']);
                        Notification::make()->title('Report resolved.')->success()->send();
                    } catch (BusinessRuleException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                    $this->record->refresh();
                }),
        ];
    }

    public function getHeading(): string
    {
        return 'Report on '.($this->record->reportedUser?->name ?? 'a removed user');
    }

    public function getSubheading(): Htmlable
    {
        $r = $this->record;

        return Hero::make(
            'Reason: '.Hero::words($r->reason).($r->deal ? ' · deal '.$r->deal->code : ''),
            pills: array_values(array_filter([
                Hero::pill(Hero::words($r->status), Hero::tone($r->status)),
                $r->outcome ? Hero::pill('Outcome: '.Hero::words($r->outcome), $r->outcome === 'no_action' ? 'white' : 'red') : null,
            ])),
            stats: [
                Hero::stat($r->reporter?->name ?? '-', 'Reported by'),
                Hero::stat(Hero::words($r->reportedUser?->account_status) ?: '-', 'Their account now'),
                Hero::stat($r->created_at->diffForHumans(short: true), 'Reported'),
            ],
            avatarUrl: $r->reportedUser?->avatarUrl(),
            initials: $r->reportedUser ? mb_strtoupper(mb_substr($r->reportedUser->name, 0, 1)) : null,
        );
    }
}

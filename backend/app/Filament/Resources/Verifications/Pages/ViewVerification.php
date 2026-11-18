<?php

namespace App\Filament\Resources\Verifications\Pages;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Verifications\VerificationResource;
use App\Models\Verification;
use App\Services\IcAccessLogger;
use App\Support\ReasonTemplates;
use App\Services\VerificationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Detail page with the two admin decisions: Approve and Reject (with reason).
 * The real work is done by VerificationService, same code the tests check.
 */
class ViewVerification extends ViewRecord
{
    protected static string $resource = VerificationResource::class;

    /** This page shows the full IC number: write it to the IC access log. */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        app(IcAccessLogger::class)->record(auth()->user(), $this->record->user_id, 'viewed_verification', $this->record);
    }

    protected function getHeaderActions(): array
    {
        $isPending = fn (Verification $record) => $record->status === Verification::STATUS_PENDING;

        return [
            Action::make('approve')
                ->label('Approve')
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->visible($isPending)
                ->requiresConfirmation()
                ->modalDescription('The face in the video matches the IC photo and the typed details match the IC.')
                ->action(function (Verification $record, VerificationService $service) {
                    $this->runDecision(fn () => $service->approve($record, auth()->user()), 'Verification approved. The user is now verified.');
                }),

            Action::make('reject')
                ->label('Reject')
                ->color('danger')
                ->icon('heroicon-o-x-circle')
                ->visible($isPending)
                ->schema([
                    ReasonTemplates::picker(ReasonTemplates::VERIFICATION_REJECT),
                    Textarea::make('reason')
                        ->label('Reason (shown to the user)')
                        ->placeholder('e.g. IC photo is blurry, please retake in good light.')
                        ->rows(4)
                        ->required()
                        ->maxLength(1000),
                ])
                ->action(function (Verification $record, array $data, VerificationService $service) {
                    $this->runDecision(fn () => $service->reject($record, auth()->user(), $data['reason']), 'Verification rejected.');
                }),
        ];
    }

    private function runDecision(callable $decision, string $successMessage): void
    {
        try {
            $decision();
            Notification::make()->title($successMessage)->success()->send();
        } catch (BusinessRuleException $e) {
            // e.g. another admin already reviewed it
            Notification::make()->title($e->getMessage())->danger()->send();
        }

        $this->record->refresh(); // show the new status on the page
    }

    public function getHeading(): string
    {
        return $this->record->full_name;
    }

    public function getSubheading(): Htmlable
    {
        $v = $this->record;
        $attempts = Verification::where('user_id', $v->user_id)->count();

        return Hero::make(
            'IC verification for '.($v->user?->email ?? 'a removed user'),
            pills: [Hero::pill(Hero::words($v->status), Hero::tone($v->status))],
            stats: [
                Hero::stat($v->created_at->diffForHumans(short: true), 'Submitted'),
                Hero::stat($attempts, $attempts === 1 ? 'Attempt' : 'Attempts by this user'),
                Hero::stat($v->reviewer?->name ?? 'Not yet', 'Reviewed by'),
            ],
            avatarUrl: $v->user?->avatarUrl(),
            initials: mb_strtoupper(mb_substr($v->full_name, 0, 1)),
        );
    }
}

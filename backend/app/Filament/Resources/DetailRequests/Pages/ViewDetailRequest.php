<?php

namespace App\Filament\Resources\DetailRequests\Pages;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\DetailRequests\DetailRequestResource;
use App\Models\DetailRequest;
use App\Services\DetailRequestService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

/** Approve (release the details for 30 days) or reject, with a note the requester sees. */
class ViewDetailRequest extends ViewRecord
{
    protected static string $resource = DetailRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->decide('approve', 'Approve and release', 'success'), $this->decide('reject', 'Reject', 'danger')];
    }

    private function decide(string $name, string $label, string $color): Action
    {
        return Action::make($name)
            ->label($label)
            ->color($color)
            ->visible(fn (DetailRequest $record) => $record->status === DetailRequest::STATUS_PENDING
                && auth()->user()->can($record->stage === 2 ? 'disclose-to-authorities' : 'release-contact-details'))
            ->requiresConfirmation()
            ->schema([Textarea::make('note')->label('Note to the requester')->required()->maxLength(1000)])
            ->action(function (DetailRequest $record, array $data, DetailRequestService $service) use ($name) {
                try {
                    $name === 'approve' ? $service->approve($record, auth()->user(), $data['note']) : $service->reject($record, auth()->user(), $data['note']);
                    Notification::make()->title($name === 'approve' ? 'Released for 30 days. Both users were told.' : 'Rejected.')->success()->send();
                } catch (BusinessRuleException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
                $this->record->refresh();
            });
    }
}

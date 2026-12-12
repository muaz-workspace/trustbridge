<?php

namespace App\Filament\Resources\Disputes\Pages;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Disputes\DisputeResource;
use App\Models\Dispute;
use App\Services\DisputeService;
use App\Services\PoliceHoldService;
use App\Support\ReasonTemplates;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The admin's decision: full refund to the buyer, full release to the seller, or refund after return
 * (the buyer sends the item back first, so a buyer who lies cannot keep both the item and the money).
 * Both need a reason, which both users will see in the app.
 * In the same step the admin may flag or suspend the party who tried to cheat.
 */
class ViewDispute extends ViewRecord
{
    protected static string $resource = DisputeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Cannot tell who lied: keep the money held and ask both sides for a police report (decide later).
            Action::make('police_hold')
                ->label('Hold for police report')
                ->color('gray')
                ->icon('heroicon-o-shield-exclamation')
                ->visible(fn (Dispute $record) => $record->status === Dispute::STATUS_OPEN && $record->police_hold_at === null && auth()->user()->can('move-money'))
                ->modalHeading('Hold for police report')
                ->modalDescription('The money stays held. Both parties are asked to make a police report and upload it, then the police result. They are reminded every 14 days. You can still decide at any time.')
                ->schema([
                    Textarea::make('note')
                        ->label('Message to both parties (shown in the app)')
                        ->placeholder('e.g. Both of you say the other is lying. Please make a police report and upload it here.')
                        ->rows(3)->required()->maxLength(1000),
                ])
                ->action(function (Dispute $record, array $data, PoliceHoldService $policeHold) {
                    try {
                        $policeHold->holdForPolice($record, auth()->user(), $data['note']);
                        Notification::make()->title('Dispute on police hold. Both parties were told.')->success()->send();
                    } catch (BusinessRuleException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                    $this->record->refresh();
                }),
            // Before deciding: ask one or both sides a question (they answer in the app with text + photos).
            Action::make('ask_evidence')
                ->label('Ask for more evidence')
                ->color('gray')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->visible(fn (Dispute $record) => $record->status === Dispute::STATUS_OPEN && auth()->user()->can('move-money'))
                ->modalHeading('Ask for more evidence')
                ->modalDescription('They get a notification and answer in the app with text and up to 5 photos. The answer appears on this page.')
                ->schema([
                    \Filament\Forms\Components\CheckboxList::make('parties')
                        ->label('Ask')
                        ->options(fn (Dispute $record) => [
                            'buyer' => "Buyer: {$record->deal->buyer->name}",
                            'seller' => "Seller: {$record->deal->seller->name}",
                        ])
                        ->required(),
                    Textarea::make('question')
                        ->label('Question (shown to them in the app)')
                        ->placeholder('e.g. Please send a clear photo of the serial number on the back of the item.')
                        ->rows(3)
                        ->required()
                        ->maxLength(1000),
                ])
                ->action(function (Dispute $record, array $data, DisputeService $disputes) {
                    try {
                        $disputes->askForEvidence($record, auth()->user(), $data['parties'], $data['question']);
                        Notification::make()->title('Question sent.')->success()->send();
                    } catch (BusinessRuleException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                    $this->record->refresh();
                }),
            $this->decisionAction(
                Dispute::DECISION_REFUND,
                'Refund buyer',
                'danger',
                'heroicon-o-arrow-uturn-left',
                'The full amount goes back to the buyer\'s card through Stripe. The deal becomes REFUNDED.',
            ),
            $this->decisionAction(
                Dispute::DECISION_REFUND_AFTER_RETURN,
                'Refund after return',
                'warning',
                'heroicon-o-arrow-path-rounded-square',
                'The money stays held. The buyer must send the item back within '.config('trustbridge.return_days').' days (courier + tracking); '
                    .'they are refunded when the seller confirms it arrived, or automatically after '.config('trustbridge.return_check_days').' days. '
                    .'If the buyer does not send it back in time, the payment is released to the seller. Best when the buyer may be keeping a genuine item.',
            ),
            $this->decisionAction(
                Dispute::DECISION_RELEASE,
                'Release to seller',
                'success',
                'heroicon-o-check-badge',
                'The deal becomes COMPLETED and the seller payout becomes pending (pay them from the Transactions page).',
            ),
        ];
    }

    private function decisionAction(string $decision, string $label, string $color, string $icon, string $description): Action
    {
        return Action::make($decision)
            ->label($label)
            ->color($color)
            ->icon($icon)
            // Refund / release moves money: finance + super only (reviewers can still read the dispute).
            ->visible(fn (Dispute $record) => $record->status === Dispute::STATUS_OPEN && auth()->user()->can('move-money')
                // after one return round, only refund or release
                && ! ($decision === Dispute::DECISION_REFUND_AFTER_RETURN && $record->return_shipped_at !== null))
            ->requiresConfirmation()
            // Both parties agreed on this outcome in the chat: start the reason with that (the admin can still edit or decide otherwise).
            ->fillForm(function (Dispute $record) use ($decision) {
                $agreed = \App\Services\DealChatService::acceptedAgreement($record->deal);

                return $agreed && $agreed->outcome === $decision
                    ? ['reason' => 'Both parties agreed in the chat: '.\App\Models\DealAgreement::LABELS[$agreed->outcome].($agreed->note ? " ({$agreed->note})" : '').'.']
                    : [];
            })
            ->modalHeading($label)
            ->modalDescription($description)
            ->schema([
                ReasonTemplates::picker($decision === Dispute::DECISION_RELEASE ? ReasonTemplates::DISPUTE_RELEASE : ReasonTemplates::DISPUTE_REFUND),
                Textarea::make('reason')
                    ->label('Reason (shown to both buyer and seller)')
                    ->rows(4)
                    ->required()
                    ->maxLength(1000),
                Select::make('moderate_target')
                    ->label('Also take action against (optional)')
                    ->options(fn (Dispute $record) => [
                        'buyer' => "Buyer: {$record->deal->buyer->name} ({$record->deal->buyer->account_status})",
                        'seller' => "Seller: {$record->deal->seller->name} ({$record->deal->seller->account_status})",
                    ])
                    ->placeholder('No one')
                    ->visible(fn () => auth()->user()->can('moderate-users')) // finance cannot flag/suspend
                    ->live(),
                Select::make('moderate_action')
                    ->label('Action')
                    ->options(['flag' => 'Flag (warning shown to others)', 'suspend' => 'Suspend (cannot create, join or pay)'])
                    ->visible(fn (Get $get) => filled($get('moderate_target')))
                    ->required(fn (Get $get) => filled($get('moderate_target'))),
            ])
            ->action(function (Dispute $record, array $data, DisputeService $disputes) use ($decision, $label) {
                $moderation = filled($data['moderate_target'] ?? null)
                    ? ['target' => $data['moderate_target'], 'action' => $data['moderate_action']]
                    : null;

                try {
                    $disputes->resolve($record, auth()->user(), $decision, $data['reason'], $moderation);
                    Notification::make()->title("{$label}: done.")->success()->send();
                } catch (BusinessRuleException $e) {
                    // e.g. Stripe refund failed, or another admin already decided
                    Notification::make()->title($e->getMessage())->danger()->send();
                }

                $this->record->refresh();
            });
    }

    public function getHeading(): string
    {
        return 'Dispute: '.$this->record->deal->title;
    }

    public function getSubheading(): Htmlable
    {
        $dispute = $this->record;
        $deal = $dispute->deal;

        return Hero::make(
            'Deal '.$deal->code.' · reason: '.Hero::words($dispute->reason),
            pills: array_values(array_filter([
                Hero::pill(Hero::words($dispute->status), Hero::tone($dispute->status)),
                $dispute->decision ? Hero::pill(match ($dispute->decision) {
                    Dispute::DECISION_REFUND => 'Refunded to buyer',
                    Dispute::DECISION_REFUND_AFTER_RETURN => 'Refund after return',
                    default => 'Released to seller',
                }, Hero::tone($dispute->decision)) : null,
                $dispute->return_problem ? Hero::pill('Seller: problem with the return', 'red') : null,
                $dispute->evidenceRequests->contains(fn ($q) => $q->isOpen()) ? Hero::pill('Waiting for an answer', 'white') : null,
                ($agreed = \App\Services\DealChatService::acceptedAgreement($deal))
                    ? Hero::pill('Both parties agreed: '.\App\Models\DealAgreement::LABELS[$agreed->outcome], 'white') : null,
                $dispute->isOnPoliceHold() ? Hero::pill('On police hold, '.$dispute->police_hold_at->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE), 'white') : null,
                $dispute->seller_response ? Hero::pill('Seller responded', 'white') : Hero::pill('No seller response yet', 'white'),
            ])),
            stats: [
                Hero::stat(Hero::rm($deal->price), 'Held by Stripe'),
                Hero::stat($deal->buyer?->name ?? '-', 'Buyer'),
                Hero::stat($deal->seller?->name ?? '-', 'Seller'),
                Hero::stat($dispute->created_at->diffForHumans(short: true), 'Raised'),
            ],
        );
    }
}

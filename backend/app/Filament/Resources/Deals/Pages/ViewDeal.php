<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Deal;
use App\Services\PaymentService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;

class ViewDeal extends ViewRecord
{
    protected static string $resource = DealResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('receipt')
                ->label('Download receipt')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn (Deal $record) => in_array($record->status, \App\Http\Controllers\Api\ReceiptController::STATUSES, true))
                ->url(fn (Deal $record) => \App\Http\Controllers\Api\ReceiptController::signedUrl($record))
                ->openUrlInNewTab(),

            // After the admin has sent the money to the seller's bank account.
            Action::make('recordPayout')
                ->label('Record seller payout')
                ->color('success')
                ->icon('heroicon-o-banknotes')
                ->visible(fn (Deal $record) => $record->isSellerPayoutPending() && auth()->user()->can('move-money'))
                ->modalHeading('Record seller payout')
                ->modalDescription(fn (Deal $record) => sprintf(
                    'Confirm you have transferred RM%s to %s, %s account %s.',
                    number_format((float) $record->price, 2),
                    $record->seller->payout_account_holder,
                    $record->seller->payout_bank_name,
                    $record->seller->payout_account_number,
                ))
                ->schema([
                    TextInput::make('reference')
                        ->label('Bank transfer reference')
                        ->required()
                        ->maxLength(100),
                ])
                ->action(function (Deal $record, array $data, PaymentService $payments) {
                    try {
                        $payments->recordSellerPayout($record, auth()->user(), $data['reference']);
                        Notification::make()->title('Seller payout recorded.')->success()->send();
                    } catch (BusinessRuleException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }

                    $this->record->refresh();
                }),
        ];
    }

    public function getHeading(): string
    {
        return $this->record->title;
    }

    public function getSubheading(): Htmlable
    {
        $deal = $this->record;

        return Hero::make(
            'Deal '.$deal->code.' · '.Hero::words($deal->category).' · '.Hero::words($deal->item_condition),
            pills: array_values(array_filter([
                Hero::pill(Hero::words($deal->status), Hero::tone($deal->status)),
                $deal->isSellerPayoutPending() ? Hero::pill('Seller payout pending', 'amber') : null,
                $deal->seller_paid_at ? Hero::pill('Seller paid', 'green') : null,
            ])),
            stats: [
                Hero::stat(Hero::rm($deal->price), 'Price'),
                Hero::stat($deal->seller?->name ?? '-', 'Seller'),
                Hero::stat($deal->buyer?->name ?? 'Not joined yet', 'Buyer'),
                Hero::stat($deal->inspection_days.' day(s)', 'Inspection period'),
            ],
        );
    }
}

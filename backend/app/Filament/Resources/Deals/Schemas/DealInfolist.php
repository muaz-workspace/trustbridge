<?php

namespace App\Filament\Resources\Deals\Schemas;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Disputes\DisputeResource;
use App\Filament\Support\ChatTranscript;
use App\Models\Deal;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Transaction detail: terms, parties, Stripe ids, shipping, seller payout and status history. */
class DealInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Deal')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('code')->copyable()->weight('bold'),
                        TextEntry::make('status')->badge()->formatStateUsing(fn (?string $state) => DealResource::statusLabel($state))->color(fn (string $state) => DealResource::statusColor($state)),
                        TextEntry::make('title')->columnSpanFull(),
                        TextEntry::make('price')->money('MYR'),
                        TextEntry::make('inspection_days')->suffix(' days'),
                        TextEntry::make('category'),
                        TextEntry::make('item_condition'),
                        TextEntry::make('description')->columnSpanFull()->placeholder('-'),
                        TextEntry::make('created_at')->dateTime(),
                        TextEntry::make('dispute.status')
                            ->label('Dispute')
                            ->badge()
                            ->placeholder('None')
                            ->url(fn (Deal $record) => $record->dispute ? DisputeResource::getUrl('view', ['record' => $record->dispute]) : null),
                    ]),

                Section::make('Parties')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('seller.name')->label('Seller')->placeholder('(not joined yet)')
                            ->helperText(fn (Deal $record) => $record->seller
                                ? "{$record->seller->email} · {$record->seller->verification_status} · {$record->seller->account_status}"
                                : null),
                        TextEntry::make('buyer.name')->label('Buyer')->placeholder('(not joined yet)')
                            ->helperText(fn (Deal $record) => $record->buyer
                                ? "{$record->buyer->email} · {$record->buyer->verification_status} · {$record->buyer->account_status}"
                                : null),
                        TextEntry::make('creator.name')->label('Created by'),
                        TextEntry::make('accepted_at')->label('Joined at')->dateTime()->placeholder('-'),
                    ]),

                Section::make('Stripe')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('stripe_checkout_session_id')->label('Checkout session')->copyable()->placeholder('-'),
                        TextEntry::make('stripe_payment_intent_id')->label('Payment intent')->copyable()->placeholder('-'),
                        TextEntry::make('paid_at')->label('Funds held since')->dateTime()->placeholder('-'),
                        TextEntry::make('stripe_refund_id')->label('Refund')->copyable()->placeholder('-'),
                    ]),

                Section::make('Seller payout')
                    ->description('Release = pay the seller by bank transfer, then record the reference with the button at the top.')
                    ->columns(2)
                    ->visible(fn (Deal $record) => $record->status === Deal::STATUS_COMPLETED)
                    ->schema([
                        TextEntry::make('payout_status')
                            ->label('Status')
                            ->badge()
                            ->state(fn (Deal $record) => $record->seller_paid_at ? 'Paid' : 'Pending')
                            ->color(fn (string $state) => $state === 'Paid' ? 'success' : 'warning'),
                        TextEntry::make('price')->label('Amount to pay')->money('MYR'),
                        TextEntry::make('seller.payout_bank_name')->label('Bank'),
                        TextEntry::make('seller.payout_account_holder')->label('Account holder'),
                        TextEntry::make('seller.payout_account_number')->label('Account number')->copyable(),
                        TextEntry::make('seller_payout_reference')->label('Bank reference')->placeholder('-'),
                        TextEntry::make('seller_paid_at')->label('Paid at')->dateTime()->placeholder('-'),
                        TextEntry::make('sellerPaidBy.name')->label('Recorded by')->placeholder('-'),
                    ]),

                ChatTranscript::section(fn (Deal $record) => $record),

                Section::make('Shipping')
                    ->columns(2)
                    ->visible(fn (Deal $record) => $record->shipment !== null)
                    ->schema([
                        TextEntry::make('shipment.courier')->label('Courier'),
                        TextEntry::make('shipment.tracking_number')->label('Tracking number')->copyable(),
                        TextEntry::make('shipment.serial_number')->label('Serial no. / IMEI')->copyable()->placeholder('Not given'),
                        TextEntry::make('shipment.shipped_at')->label('Shipped at')->dateTime(),
                        ImageEntry::make('shipment_proof')
                            ->label('Proof photo')
                            ->state(fn (Deal $record) => $record->shipment?->proof_photo_path
                                ? DealResource::fileUrl('shipments', $record->shipment->id)
                                : null)
                            ->imageHeight(160)
                            ->placeholder('-'),
                        // Custom view: it prints its own label, the player and the upload time ("Not recorded" if missing).
                        ViewEntry::make('unboxing_video')
                            ->hiddenLabel()
                            ->columnSpanFull()
                            ->view('filament.unboxing-video')
                            ->state(fn (Deal $record) => $record->shipment?->unboxing_video_path ? [
                                'url' => DealResource::fileUrl('unboxing-videos', $record->shipment->id),
                                'uploaded_at' => $record->shipment->unboxing_uploaded_at?->format('j M Y, g:i A'),
                            ] : null),
                    ]),

                Section::make('Item photos')
                    ->columnSpanFull()
                    ->schema([
                        ImageEntry::make('item_photos')
                            ->hiddenLabel()
                            ->state(fn (Deal $record) => $record->photos
                                ->map(fn ($photo) => DealResource::fileUrl('deal-photos', $photo->id))
                                ->all())
                            ->imageHeight(160)
                            ->placeholder('No photos'),
                    ]),

                Section::make('Status history')
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('events')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('When'),
                                TableColumn::make('From'),
                                TableColumn::make('To'),
                                TableColumn::make('By'),
                                TableColumn::make('Note'),
                            ])
                            ->schema([
                                TextEntry::make('created_at')->dateTime(),
                                TextEntry::make('from_status')->placeholder('(new)')->formatStateUsing(fn (?string $state) => DealResource::statusLabel($state)),
                                TextEntry::make('to_status')->badge()->formatStateUsing(fn (?string $state) => DealResource::statusLabel($state))->color(fn (string $state) => DealResource::statusColor($state)),
                                TextEntry::make('actor.name')->placeholder('System / Stripe'),
                                TextEntry::make('note')->placeholder('-'),
                            ]),
                    ]),
            ]);
    }
}

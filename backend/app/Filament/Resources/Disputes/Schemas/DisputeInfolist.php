<?php

namespace App\Filament\Resources\Disputes\Schemas;

use App\Filament\Resources\Deals\DealResource;
use App\Filament\Support\ChatTranscript;
use App\Models\Dispute;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Everything the admin needs to decide (DESIGN.md section 6 step 4):
 * deal terms, item photos, shipping proof, and both sides' evidence.
 */
class DisputeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        // Evidence photo URLs uploaded by one side ('buyer' or 'seller').
        $evidenceFrom = fn (string $side) => fn (Dispute $record) => $record->evidence
            ->filter(fn ($item) => $side === 'buyer'
                ? $item->user_id === $record->deal->buyer_id
                : $item->user_id === $record->deal->seller_id)
            ->map(fn ($item) => DealResource::fileUrl('dispute-evidence', $item->id))
            ->values()
            ->all();

        return $schema
            ->columns(2)
            ->components([
                Section::make('Dispute')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('status')->badge()->color(fn (string $state) => $state === 'open' ? 'danger' : 'success'),
                        TextEntry::make('reason')->badge()->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state)),
                        TextEntry::make('created_at')->label('Raised at')->dateTime(),
                        TextEntry::make('deal.shipped_at')->label('Shipped at')->dateTime(),
                        // Compare with the number in the buyer's photos (and in the return parcel): no swapping a real item for a copy.
                        TextEntry::make('deal.shipment.serial_number')->label('Serial no. / IMEI (recorded by the seller)')
                            ->copyable()->weight('bold')->placeholder('Not given')->columnSpanFull(),
                    ]),

                Section::make('Decision')
                    ->columns(2)
                    ->visible(fn (Dispute $record) => $record->status === Dispute::STATUS_RESOLVED)
                    ->schema([
                        TextEntry::make('decision')->badge()
                            ->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state))
                            ->color(fn (string $state) => $state === 'release' ? 'success' : 'warning'),
                        TextEntry::make('decider.name')->label('Decided by'),
                        TextEntry::make('decided_at')->dateTime(),
                        TextEntry::make('decision_reason')->columnSpanFull(),
                    ]),

                ChatTranscript::section(fn (Dispute $record) => $record->deal),

                // Police hold: each side's police report and, later, the police result
                Section::make('Police reports')
                    ->columnSpanFull()
                    ->visible(fn (Dispute $record) => $record->police_hold_at !== null)
                    ->schema([
                        TextEntry::make('police_hold_at')->label('On hold since')->dateTime(),
                        TextEntry::make('police_hold_note')->label('Message to the parties'),
                        RepeatableEntry::make('policeReports')
                            ->label('Uploads')
                            ->placeholder('Nothing uploaded yet')
                            ->columns(4)
                            ->schema([
                                TextEntry::make('from')->label('From')->badge()
                                    ->state(fn ($record) => $record->user_id === $record->dispute->deal->buyer_id ? 'buyer' : 'seller'),
                                TextEntry::make('kind')->label('Document')->badge()
                                    ->formatStateUsing(fn (string $state) => $state === 'result' ? 'Police result' : 'Police report'),
                                TextEntry::make('report_number')->label('Report no.')->copyable(),
                                TextEntry::make('created_at')->label('Uploaded')->dateTime(),
                                TextEntry::make('file')->label('File')->state('Open file')
                                    ->url(fn ($record) => DealResource::fileUrl('police-reports', $record->id), shouldOpenInNewTab: true),
                                TextEntry::make('note')->columnSpan(3)->placeholder('-'),
                            ]),
                    ]),

                // "Ask for more evidence": the admin's questions and the answers (photos are in the evidence above)
                Section::make('Questions to the buyer / seller')
                    ->columnSpanFull()
                    ->visible(fn (Dispute $record) => $record->evidenceRequests->isNotEmpty())
                    ->schema([
                        RepeatableEntry::make('evidenceRequests')
                            ->hiddenLabel()
                            ->columns(2)
                            ->schema([
                                TextEntry::make('party')->label('Asked')->badge(),
                                TextEntry::make('created_at')->label('Asked at')->dateTime(),
                                TextEntry::make('question')->columnSpanFull(),
                                TextEntry::make('answer')->columnSpanFull()->placeholder('No answer yet'),
                            ]),
                    ]),

                // Refund after return: the parcel the buyer sent back, and the seller's report if it was not right
                Section::make('Item sent back')
                    ->columns(2)
                    ->columnSpanFull()
                    ->visible(fn (Dispute $record) => $record->return_shipped_at !== null)
                    ->schema([
                        TextEntry::make('return_courier')->label('Courier'),
                        TextEntry::make('return_tracking_number')->label('Tracking number')->copyable(),
                        TextEntry::make('return_shipped_at')->label('Sent back at')->dateTime(),
                        TextEntry::make('deal.shipment.serial_number')->label('Serial no. / IMEI the seller recorded')->placeholder('Not given'),
                        ImageEntry::make('return_proof')
                            ->label('Return parcel photo')
                            ->state(fn (Dispute $record) => $record->return_proof_photo_path ? DealResource::fileUrl('return-proofs', $record->id) : null)
                            ->imageHeight(140)
                            ->placeholder('-'),
                        TextEntry::make('return_problem')->label('Seller: problem with the returned item')
                            ->columnSpanFull()->placeholder('No problem reported')->color('danger'),
                    ]),

                Section::make('Deal terms')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('deal.code')->label('Deal')
                            ->url(fn (Dispute $record) => DealResource::getUrl('view', ['record' => $record->deal])),
                        TextEntry::make('deal.price')->label('Amount held')->money('MYR'),
                        TextEntry::make('deal.title')->label('Item'),
                        TextEntry::make('deal.item_condition')->label('Condition (as agreed)'),
                        TextEntry::make('deal.description')->label('Description (as agreed)')->columnSpanFull()->placeholder('-'),
                        ImageEntry::make('item_photos')
                            ->label('Item photos (from the deal)')
                            ->columnSpanFull()
                            ->state(fn (Dispute $record) => $record->deal->photos
                                ->map(fn ($photo) => DealResource::fileUrl('deal-photos', $photo->id))->all())
                            ->imageHeight(140)
                            ->placeholder('No photos'),
                    ]),

                Section::make('Buyer')
                    ->description(fn (Dispute $record) => $record->deal->buyer->name.' · '.$record->deal->buyer->email)
                    ->schema([
                        TextEntry::make('description')->label('Complaint'),
                        ImageEntry::make('buyer_evidence')
                            ->label('Buyer evidence')
                            ->state($evidenceFrom('buyer'))
                            ->imageHeight(140)
                            ->placeholder('No photos'),
                        // Custom view: it prints its own label, the player and the upload time ("Not recorded" if missing).
                        ViewEntry::make('unboxing_video')
                            ->hiddenLabel()
                            ->columnSpanFull()
                            ->view('filament.unboxing-video')
                            ->state(fn (Dispute $record) => $record->deal->shipment?->unboxing_video_path ? [
                                'url' => DealResource::fileUrl('unboxing-videos', $record->deal->shipment->id),
                                'uploaded_at' => $record->deal->shipment->unboxing_uploaded_at?->format('j M Y, g:i A'),
                            ] : null),
                    ]),

                Section::make('Seller')
                    ->description(fn (Dispute $record) => $record->deal->seller->name.' · '.$record->deal->seller->email)
                    ->schema([
                        TextEntry::make('seller_response')->label('Response')->placeholder('The seller has not responded yet.'),
                        ImageEntry::make('seller_evidence')
                            ->label('Seller evidence')
                            ->state($evidenceFrom('seller'))
                            ->imageHeight(140)
                            ->placeholder('No photos'),
                        TextEntry::make('deal.shipment.courier')->label('Courier')
                            ->helperText(fn (Dispute $record) => 'Tracking: '.$record->deal->shipment?->tracking_number
                                .' · Serial / IMEI: '.($record->deal->shipment?->serial_number ?: 'not given')),
                        ImageEntry::make('shipment_proof')
                            ->label('Shipping proof')
                            ->state(fn (Dispute $record) => $record->deal->shipment?->proof_photo_path
                                ? DealResource::fileUrl('shipments', $record->deal->shipment->id)
                                : null)
                            ->imageHeight(140)
                            ->placeholder('-'),
                    ]),
            ]);
    }
}

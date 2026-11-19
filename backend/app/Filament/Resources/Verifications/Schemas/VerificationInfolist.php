<?php

namespace App\Filament\Resources\Verifications\Schemas;

use App\Models\Verification;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The detail page: typed details next to the IC images and face video,
 * so the admin can check the face matches the IC photo.
 */
class VerificationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        // URL of our admin-only file route (see PrivateFileController)
        $fileUrl = fn (string $file) => fn (Verification $record) => route('admin.private.verification', [$record, $file]);

        return $schema
            ->columns(2)
            ->components([
                Section::make('Applicant')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('user.name')->label('Account name'),
                        TextEntry::make('user.email')->label('Account email'),
                        TextEntry::make('user.phone')->label('Phone')->formatStateUsing(fn (?string $state) => \App\Support\Phone::pretty($state)),
                        TextEntry::make('created_at')->label('Submitted')->dateTime(),
                        TextEntry::make('full_name')->label('Full name (typed)'),
                        TextEntry::make('ic_number')->label('IC number (typed)'),
                        // Same IC on another account = possible duplicate or stolen identity. Found via the hash.
                        TextEntry::make('ic_used_by')->label('Same IC number on other accounts')
                            ->state(fn (Verification $record) => Verification::whereIcNumber($record->ic_number)
                                ->where('user_id', '!=', $record->user_id)
                                ->with('user')->get()
                                ->map(fn (Verification $v) => ($v->user?->name ?? 'Removed user')." (#{$v->user_id}, {$v->status})")
                                ->unique()->implode(', ') ?: null)
                            ->placeholder('None')
                            ->color('danger')
                            ->columnSpanFull(),
                        // Hint from the phone (ML Kit read the IC front photo). The reviewer still looks at the photo.
                        TextEntry::make('ic_photo_check')
                            ->label('IC number read from the photo')
                            ->state(fn (Verification $record) => match ($record->ic_photo_check) {
                                'match' => 'Matches the typed number',
                                'mismatch' => 'Does NOT match: photo shows '.$record->ic_photo_number,
                                'unreadable' => 'Could not be read ('.str_replace('_', ' ', match ($record->ic_photo_problem) {
                                    'blurry' => 'photo blurry',
                                    'dark' => 'photo too dark',
                                    'glare' => 'glare on the card',
                                    default => 'no IC number found',
                                }).'): check the photo by eye',
                                default => null,
                            })
                            ->placeholder('Not checked (older app)')
                            ->badge()
                            ->color(fn (Verification $record) => match ($record->ic_photo_check) {
                                'match' => 'success', 'mismatch' => 'danger', default => 'warning',
                            })
                            ->helperText('Read on the phone by ML Kit. A hint only: always compare the IC photo yourself.')
                            ->columnSpanFull(),
                        TextEntry::make('liveness_challenge')
                            ->label('Liveness challenge')
                            ->helperText('The user had to do these actions in the video.'),
                        TextEntry::make('status')
                            ->badge()
                            ->color(fn (string $state) => match ($state) {
                                Verification::STATUS_PENDING => 'warning',
                                Verification::STATUS_APPROVED => 'success',
                                Verification::STATUS_REJECTED => 'danger',
                            }),
                    ]),

                Section::make('Review')
                    ->columns(2)
                    ->visible(fn (Verification $record) => $record->status !== Verification::STATUS_PENDING)
                    ->schema([
                        TextEntry::make('reviewer.name')->label('Reviewed by'),
                        TextEntry::make('reviewed_at')->dateTime(),
                        TextEntry::make('reject_reason')->columnSpanFull()->placeholder('-'),
                    ]),

                Section::make('IC card')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        ImageEntry::make('ic_front_path')->label('IC front')
                            ->state($fileUrl('ic-front'))->imageHeight(220)
                            ->url($fileUrl('ic-front'), shouldOpenInNewTab: true),
                        ImageEntry::make('ic_back_path')->label('IC back')
                            ->state($fileUrl('ic-back'))->imageHeight(220)
                            ->url($fileUrl('ic-back'), shouldOpenInNewTab: true),
                    ]),

                Section::make('Face video')
                    ->columnSpanFull()
                    ->schema([
                        ViewEntry::make('face_video_path')
                            ->hiddenLabel()
                            ->view('filament.verification-video')
                            ->state($fileUrl('face-video')),
                    ]),
            ]);
    }
}

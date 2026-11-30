<?php

namespace App\Filament\Support;

use App\Filament\Resources\Deals\DealResource;
use App\Models\Deal;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Illuminate\Support\HtmlString;

/**
 * Read-only chat between buyer and seller, for the admin (deal page and dispute page).
 * The admin reads it to understand a misunderstanding; decisions still go through the normal buttons.
 */
class ChatTranscript
{
    /** @param  callable(mixed $record): ?Deal  $deal  how to get the deal from the page's record */
    public static function section(callable $deal): Section
    {
        return Section::make('Chat between buyer and seller')
            ->columnSpanFull()
            ->collapsible()
            ->visible(fn ($record) => $deal($record)?->messages()->exists())
            ->schema([
                TextEntry::make('chat')->hiddenLabel()->html()->state(function ($record) use ($deal) {
                    $d = $deal($record);
                    $rows = $d->messages()->with('user')->latest('id')->limit(300)->get()->reverse()->map(function ($m) use ($d) {
                        $who = $m->user_id === null ? 'TrustBridge' : (($m->user_id === $d->buyer_id ? 'Buyer' : 'Seller').': '.e($m->user?->name));
                        $time = $m->created_at->timezone('Asia/Kuala_Lumpur')->format('j M, g:i A');
                        $photoUrl = $m->photo_path ? DealResource::fileUrl('chat-photos', $m->id) : null;
                        $photo = match (true) {
                            $photoUrl !== null => ' <a href="'.e($photoUrl).'" target="_blank">[photo]</a>',
                            $m->photo_path !== null => ' <span style="color:#6b7280">[photo]</span>', // role may not open it
                            default => '',
                        };
                        $style = $m->user_id === null ? 'color:#6b7280;font-style:italic' : '';

                        return "<div style=\"margin:4px 0;{$style}\"><strong>{$who}</strong> <span style=\"color:#6b7280\">{$time}</span><br>".nl2br(e((string) $m->body)).$photo.'</div>';
                    });

                    return new HtmlString($rows->implode(''));
                }),
            ]);
    }
}

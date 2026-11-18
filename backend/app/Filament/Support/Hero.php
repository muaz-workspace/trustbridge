<?php

namespace App\Filament\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * The content under a page title, inside the gradient page header (styles: filament/theme.blade.php).
 * Same building blocks as the app's headers: avatar, Pill(...) and HeaderStat(...).
 *
 *   Hero::make('Check each IC and face video.', pills: [Hero::pill('verified', 'green')], stats: [Hero::stat('3', 'Pending')])
 *
 * Filament puts the subheading inside a <p>, so the view uses only <span> elements.
 */
class Hero
{
    /**
     * @param  list<array{label: string, tone: string}>  $pills
     * @param  list<array{value: string, label: string}>  $stats
     */
    public static function make(?string $text = null, array $pills = [], array $stats = [], ?string $avatarUrl = null, ?string $initials = null): Htmlable
    {
        return new HtmlString(view('filament.hero', compact('text', 'pills', 'stats', 'avatarUrl', 'initials'))->render());
    }

    /** tone: white, green, amber, red, blue, gray */
    public static function pill(string $label, string $tone = 'white'): array
    {
        return ['label' => $label, 'tone' => $tone];
    }

    public static function stat(string|int $value, string $label): array
    {
        return ['value' => (string) $value, 'label' => $label];
    }

    public static function rm(float|string|null $amount): string
    {
        return 'RM'.number_format((float) $amount, 2);
    }

    /** Pill colour for the usual status words. */
    public static function tone(?string $status): string
    {
        return match (strtolower((string) $status)) {
            'verified', 'approved', 'active', 'completed', 'resolved', 'release', 'funds_held', 'shipped' => 'green',
            'pending', 'flagged', 'awaiting_payment', 'payment_pending', 'pending_acceptance', 'open' => 'amber',
            'rejected', 'suspended', 'disputed', 'refunded', 'refund' => 'red',
            'cancelled', 'unverified' => 'gray',
            default => 'white',
        };
    }

    /** "FUNDS_HELD" -> "Funds held" */
    public static function words(?string $value): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', (string) $value)));
    }
}

<?php

namespace App\Support;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Ready-made reasons for admin decisions, so admins do not type the same thing every time and users
 * get a clear, polite explanation. The admin picks one or more, the text box is filled in, and the admin
 * can still edit it before saving. Only the final text is saved (the template keys are not stored).
 */
class ReasonTemplates
{
    /** Reject an IC verification (shown to the user in the app, so it tells them what to fix). */
    public const VERIFICATION_REJECT = [
        'blurry' => ['IC photo blurry', 'The IC photo is blurry. Please retake it in good light and hold the phone steady.'],
        'cut_off' => ['IC cut off', 'Part of the IC is cut off. Make sure all four corners of the card are in the photo.'],
        'glare' => ['Glare on IC', 'There is glare on the IC, so some details cannot be read. Please retake it away from direct light.'],
        'not_original' => ['Not the original IC', 'The IC looks like a photocopy or a photo of a screen. Please photograph your original IC card.'],
        'name_mismatch' => ['Name does not match', 'The full name you typed does not match the name on your IC. Please type it exactly as on the card.'],
        'ic_mismatch' => ['IC number does not match', 'The IC number you typed does not match the number on your IC.'],
        'face_unclear' => ['Face not clear', 'Your face is not clear in the video. Please record again in good light, without a cap, mask or sunglasses.'],
        'face_mismatch' => ['Face does not match IC', 'The face in the video does not match the photo on the IC.'],
        'challenge_missed' => ['Video steps not done', 'The actions asked for in the video were not done. Please record again and follow the steps on the screen.'],
        'duplicate' => ['IC used on another account', 'This IC number is already used by another TrustBridge account. Please contact support if this is your IC.'],
    ];

    /** Dispute decided for the BUYER (full refund). Shown to both buyer and seller. */
    public const DISPUTE_REFUND = [
        'not_delivered' => ['No proof of delivery', 'The seller could not show that the item was delivered to the buyer.'],
        'not_as_described' => ['Not as described', 'The evidence shows the item is not as described in the deal (model, condition or specification).'],
        'damaged' => ['Arrived damaged', 'The evidence shows the item arrived damaged, and the seller could not show it was sent in good condition.'],
        'not_genuine' => ['Not genuine', 'The evidence shows the item is not genuine.'],
        'missing_parts' => ['Missing parts', 'The evidence shows parts or accessories listed in the deal were missing.'],
        'seller_silent' => ['Seller did not respond', 'The seller did not respond to the dispute with any evidence.'],
    ];

    /** Dispute decided for the SELLER (release). Shown to both buyer and seller. */
    public const DISPUTE_RELEASE = [
        'delivered_ok' => ['Delivered as described', 'The tracking and photos show the item was delivered as described in the deal.'],
        'matches_listing' => ['Matches the deal', 'The evidence shows the item matches the deal description.'],
        'no_evidence' => ['Buyer gave no evidence', 'The buyer did not provide enough evidence of a problem with the item.'],
        'after_delivery' => ['Problem after delivery', 'The evidence suggests the problem happened after delivery, not before.'],
        'change_of_mind' => ['Change of mind', 'A change of mind is not covered: the item was delivered as described.'],
    ];

    /**
     * "Quick reasons" multi-select that fills the [target] text box.
     * dehydrated(false): the selection is only a helper and is not sent to the action.
     *
     * @param  array<string, array{0: string, 1: string}>  $templates
     */
    public static function picker(array $templates, string $target = 'reason'): Select
    {
        return Select::make('templates')
            ->label('Quick reasons (optional)')
            ->helperText('Pick one or more: the text below is filled in and you can still edit it.')
            ->multiple()
            ->options(array_map(fn (array $t) => $t[0], $templates))
            ->live()
            ->dehydrated(false)
            ->afterStateUpdated(fn (?array $state, Set $set) => $set($target, self::text($templates, $state ?? [])));
    }

    /** The chosen templates as one text, in the order they are listed above (one per line). */
    public static function text(array $templates, array $keys): string
    {
        return implode("\n", array_map(fn (array $t) => $t[1], array_intersect_key($templates, array_flip($keys))));
    }
}

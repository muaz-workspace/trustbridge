<?php

namespace App\Support;

use App\Http\Controllers\Api\DealController as ApiDealController;
use App\Http\Resources\DealResource;
use App\Models\Deal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The web app shows a deal with EXACTLY the data the Android app gets (DealResource):
 * the same available actions, the same signed photo links, the same hidden fields (no Stripe ids, no bank details).
 * Dates come back as ISO text; the pages format them with WebDeal::date().
 */
class WebDeal
{
    public static function toArray(Deal $deal, Request $request, ?array $relations = null): array
    {
        $deal->load($relations ?? ApiDealController::DETAIL_RELATIONS);

        return json_decode((new DealResource($deal))->toResponse($request)->getContent(), true)['data'];
    }

    /** "22 Dec 2026, 3:15 pm" (Malaysia time), or "" when empty. */
    public static function date(?string $iso): string
    {
        return $iso ? Carbon::parse($iso)->timezone('Asia/Kuala_Lumpur')->format('j M Y, g:i a') : '';
    }

    /** "in 3 days" / "2 hours ago". */
    public static function ago(?string $iso): string
    {
        return $iso ? Carbon::parse($iso)->diffForHumans() : '';
    }

    /** FUNDS_HELD -> "Funds held" (same words as the admin panel). */
    public static function status(string $status): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', $status)));
    }

    /** Short "what happens now" line for a deal, from the user's side. */
    public static function nextStep(array $d): string
    {
        $mine = $d['my_role'];
        $actions = $d['available_actions'];

        return match (true) {
            in_array('pay', $actions, true) => 'Pay to put the money in Stripe\'s hands.',
            in_array('ship', $actions, true) => 'Ship the item and add the tracking number.',
            in_array('record_unboxing', $actions, true) => 'Record the unboxing video when the parcel arrives.',
            in_array('confirm', $actions, true) => 'Check the item, then confirm or report a problem.',
            in_array('respond', $actions, true) => 'The buyer reported a problem. Give your side.',
            in_array('answer_request', $actions, true) => 'The admin asked you a question.',
            in_array('police_upload', $actions, true) => 'Upload your police report.',
            in_array('return', $actions, true) => 'Send the item back to the seller.',
            in_array('confirm_return', $actions, true) => 'Check the returned item.',
            in_array('review', $actions, true) => 'Rate the other party.',
            $d['status'] === Deal::STATUS_PENDING_ACCEPTANCE => 'Waiting for the other party to join with code '.$d['code'].'.',
            $d['status'] === Deal::STATUS_AWAITING_PAYMENT, $d['status'] === Deal::STATUS_PAYMENT_PENDING => 'Waiting for the buyer to pay.',
            $d['status'] === Deal::STATUS_FUNDS_HELD => 'Money is held by Stripe. Waiting for the seller to ship.',
            $d['status'] === Deal::STATUS_SHIPPED => 'Shipped. Waiting for the buyer to check the item.',
            $d['status'] === Deal::STATUS_DISPUTED => 'In dispute. The admin will decide.',
            $d['status'] === Deal::STATUS_RETURN_REQUESTED => 'Waiting for the buyer to send the item back.',
            $d['status'] === Deal::STATUS_RETURN_SHIPPED => 'Item on its way back to the seller.',
            $d['status'] === Deal::STATUS_COMPLETED => $mine === 'seller' && ($d['seller_payout']['status'] ?? null) === 'pending'
                ? 'Completed. TrustBridge is sending the money to your bank.' : 'Completed.',
            $d['status'] === Deal::STATUS_REFUNDED => 'Refunded to the buyer.',
            default => 'Cancelled.',
        };
    }
}

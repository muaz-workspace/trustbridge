<?php

namespace App\Listeners;

use App\Events\DealStatusChanged;
use App\Events\DisputeResponded;
use App\Events\ReviewSubmitted;
use App\Events\SellerPaidOut;
use App\Events\VerificationReviewed;
use App\Models\Deal;
use App\Models\Verification;
use App\Services\Notifier;

/**
 * Every push notification text in one place.
 * Laravel finds the handle...() methods automatically by their event type (event discovery).
 * `deal_id` in the data lets the app open the deal when the notification is tapped.
 */
class SendPushNotifications
{
    public function __construct(private Notifier $notifier) {}

    public function handleDealStatusChanged(DealStatusChanged $event): void
    {
        $deal = $event->deal->fresh(['seller', 'buyer', 'shipment']);
        $title = $deal->title;
        $price = 'RM'.number_format((float) $deal->price, 2);
        $seller = $deal->seller;
        $buyer = $deal->buyer;
        $send = fn ($user, string $heading, string $body) => $this->notifier->notify($user, $heading, $body, ['deal_id' => $deal->id]);
        $date = fn ($time) => $time?->timezone('Asia/Kuala_Lumpur')->format('j M, g:i A');

        switch ($event->to) {
            case Deal::STATUS_AWAITING_PAYMENT:
                if ($event->from === Deal::STATUS_PENDING_ACCEPTANCE) {
                    $creator = $deal->creator_id === $seller?->id ? $seller : $buyer;
                    $joiner = $event->actor?->name ?? 'Someone';
                    $send($creator, "{$joiner} joined your deal", $creator?->id === $seller?->id
                        ? "{$title}: waiting for the buyer to pay."
                        : "{$title}: you can pay now.");
                } else { // checkout expired or payment failed
                    $send($buyer, 'Payment not completed', "{$title}: no money was taken. You can try again.");
                }
                break;

            case Deal::STATUS_FUNDS_HELD:
                $send($seller, 'Payment received - ship now', "{$title}: {$price} is held by TrustBridge. Ship by {$date($deal->shipBy())}.");
                $send($buyer, 'Payment confirmed', "{$price} for {$title} is held safely until you confirm the item.");
                break;

            case Deal::STATUS_SHIPPED:
                $courier = $deal->shipment ? " with {$deal->shipment->courier} ({$deal->shipment->tracking_number})" : '';
                $send($buyer, 'Your item is on the way', "{$title} was shipped{$courier}. Check it and confirm, or report a problem by {$date($deal->inspectionEndsAt())}.");
                break;

            case Deal::STATUS_DISPUTED:
                $send($seller, 'Problem reported', "The buyer reported a problem with {$title}. Open the deal to respond.");
                break;

            case Deal::STATUS_COMPLETED:
                if ($event->from === Deal::STATUS_DISPUTED) {
                    $send($seller, 'Dispute decided: payment released', "Admin released {$price} for {$title} to you. TrustBridge will transfer it to your bank.");
                    $send($buyer, 'Dispute decided', "Admin released the payment for {$title} to the seller. Open the deal to see the reason.");
                } elseif ($event->actor === null) { // automatic release
                    $send($seller, 'Payment released', "{$title}: the inspection period ended. TrustBridge will transfer {$price} to your bank.");
                    $send($buyer, 'Deal completed automatically', "The inspection period for {$title} ended without a problem report.");
                } else {
                    $send($seller, 'Buyer confirmed the item', "{$title} is completed. TrustBridge will transfer {$price} to your bank.");
                }
                break;

            case Deal::STATUS_REFUNDED:
                $why = match (true) {
                    $event->from === Deal::STATUS_DISPUTED => 'Admin decided a full refund',
                    $event->actor === null => 'The seller did not ship in time',
                    default => 'The seller cancelled the deal',
                };
                $send($buyer, 'You have been refunded', "{$why} for {$title}. {$price} goes back to your card.");
                if ($event->actor?->id !== $seller?->id) {
                    $send($seller, 'Deal refunded', "{$why} for {$title}. The buyer was refunded.");
                }
                break;

            case Deal::STATUS_CANCELLED:
                $other = $event->actor?->id === $seller?->id ? $buyer : $seller;
                $send($other, 'Deal cancelled', ($event->actor?->name ?? 'The other party')." cancelled {$title}.");
                break;
        }
    }

    public function handleVerificationReviewed(VerificationReviewed $event): void
    {
        $v = $event->verification;

        if ($v->status === Verification::STATUS_APPROVED) {
            $this->notifier->notify($v->user, 'You are verified', 'You can now create and join deals.', ['screen' => 'home']);
        } else {
            $this->notifier->notify($v->user, 'Verification rejected', "Reason: {$v->reject_reason}", ['screen' => 'verify']);
        }
    }

    public function handleDisputeResponded(DisputeResponded $event): void
    {
        $deal = $event->dispute->deal;
        $this->notifier->notify($deal->buyer, 'The seller responded', "The seller replied to your dispute about {$deal->title}.", ['deal_id' => $deal->id]);
    }

    public function handleReviewSubmitted(ReviewSubmitted $event): void
    {
        $r = $event->review;
        $stars = str_repeat('★', $r->rating).str_repeat('☆', 5 - $r->rating);
        $this->notifier->notify($r->reviewee, "{$r->reviewer->name} rated you {$stars}", $r->comment ?: "For {$r->deal->title}.", ['deal_id' => $r->deal_id]);
    }

    public function handleSellerPaidOut(SellerPaidOut $event): void
    {
        $deal = $event->deal;
        $price = 'RM'.number_format((float) $deal->price, 2);
        $this->notifier->notify($deal->seller, 'Payout sent', "TrustBridge transferred {$price} for {$deal->title} to your bank (ref {$deal->seller_payout_reference}).", ['deal_id' => $deal->id]);
    }
}

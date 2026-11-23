<?php

namespace App\Http\Resources;

use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\ReportPackController;
use App\Models\Deal;
use App\Services\DealChatService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * A deal as the app sees it, from the point of view of the logged-in user.
 * Stripe ids, storage paths and bank details are never sent.
 */
class DealResource extends JsonResource
{
    /** A link to a private file that works for 60 minutes. See DealFileController. */
    private static function signedUrl(string $route, array $parameters): string
    {
        return URL::temporarySignedRoute($route, now()->addMinutes(60), $parameters);
    }

    /** The newest agreement of the open dispute (pending or accepted), as the current user sees it. */
    private function agreementFor($user): ?array
    {
        if ($this->status !== Deal::STATUS_DISPUTED) {
            return null;
        }
        $a = $this->resource->agreements()->whereIn('status', ['pending', 'accepted'])->latest('id')->first();

        return $a ? [
            'id' => $a->id,
            'outcome' => $a->outcome, // refund / release / refund_after_return
            'note' => $a->note,
            'status' => $a->status,   // pending / accepted
            'proposed_by_me' => $a->proposed_by === $user->id,
        ] : null;
    }

    private function reviewArray($review): ?array
    {
        return $review ? ['rating' => $review->rating, 'comment' => $review->comment, 'at' => $review->created_at] : null;
    }

    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'item_condition' => $this->item_condition,
            'price' => $this->price,                 // string, e.g. "4500.00" (MYR)
            'currency' => 'MYR',
            'inspection_days' => $this->inspection_days,
            'status' => $this->status,

            'my_role' => $this->roleOf($user),       // 'buyer', 'seller' or null (only previewing)
            'open_role' => $this->openRole(),        // role still free for someone to join
            'is_creator' => $this->creator_id === $user->id,
            'available_actions' => $this->actionsFor($user),
            // Link to send on WhatsApp / put in the QR code. Opens the app at "Join deal" with this code.
            'share_url' => route('deal.join', ['code' => $this->code]),

            'seller' => $this->whenLoaded('seller', fn () => $this->seller ? new PartyResource($this->seller) : null),
            'buyer' => $this->whenLoaded('buyer', fn () => $this->buyer ? new PartyResource($this->buyer) : null),

            // Photos are in private storage. We give the app short-lived signed links
            // (only users allowed to see this deal ever receive them). See DealFileController.
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn ($photo) => [
                'id' => $photo->id,
                'url' => self::signedUrl('files.deal-photo', ['photo' => $photo->id]),
            ])),

            'shipment' => $this->whenLoaded('shipment', fn () => $this->shipment ? [
                'courier' => $this->shipment->courier,
                'tracking_number' => $this->shipment->tracking_number,
                'serial_number' => $this->shipment->serial_number, // serial no. / IMEI the seller recorded, or null
                'shipped_at' => $this->shipment->shipped_at,
                // 17TRACK detects the courier from the number (J&T, Pos Laju, Ninja Van, ...)
                'tracking_url' => 'https://t.17track.net/en#nums='.rawurlencode($this->shipment->tracking_number),
                'proof_photo_url' => $this->shipment->proof_photo_path
                    ? self::signedUrl('files.shipment-proof', ['shipment' => $this->shipment->id])
                    : null,
                // Unboxing video: the buyer always sees their own; the seller only once there is a dispute
                // (it may show the buyer's home, and the seller only needs it to answer a dispute).
                'unboxing_uploaded_at' => $this->shipment->unboxing_uploaded_at,
                'unboxing_video_url' => $this->shipment->unboxing_video_path
                    && ($this->buyer_id === $user->id || ($this->seller_id === $user->id && $this->resource->dispute !== null))
                    ? self::signedUrl('files.unboxing-video', ['shipment' => $this->shipment->id])
                    : null,
            ] : null),

            // Last moment the buyer may raise a dispute; after it the money is released automatically
            'inspection_ends_at' => $this->inspectionEndsAt(),
            'auto_release_at' => $this->status === 'SHIPPED' ? $this->inspectionEndsAt() : null,
            // Chat: messages from the other party I have not read; the agreement being discussed in a dispute
            'chat_unread' => app(DealChatService::class)->unreadCount($this->resource, $user),
            'chat_open' => app(DealChatService::class)->canRead($this->resource, $user),
            'agreement' => $this->agreementFor($user),
            // Refund after return: buyer must send it back by return_due_at; seller must check it by return_check_ends_at
            'return_due_at' => $this->returnDueAt(),
            'return_check_ends_at' => $this->returnCheckEndsAt(),
            // Seller must ship before this, or the buyer is refunded automatically
            'ship_by' => $this->status === 'FUNDS_HELD' ? $this->shipBy() : null,

            'dispute' => $this->whenLoaded('dispute', fn () => $this->dispute ? [
                'id' => $this->dispute->id,
                'status' => $this->dispute->status,           // open / resolved
                'reason' => $this->dispute->reason,
                'description' => $this->dispute->description,
                'seller_response' => $this->dispute->seller_response,
                'decision' => $this->dispute->decision,       // refund / release / refund_after_return (after admin decides)
                'decision_reason' => $this->dispute->decision_reason,
                'decided_at' => $this->dispute->decided_at,
                'raised_at' => $this->dispute->created_at,
                // Refund after return: the parcel the buyer sent back, and the seller's problem report (if any)
                'return' => $this->dispute->return_shipped_at ? [
                    'courier' => $this->dispute->return_courier,
                    'tracking_number' => $this->dispute->return_tracking_number,
                    'tracking_url' => 'https://t.17track.net/en#nums='.rawurlencode((string) $this->dispute->return_tracking_number),
                    'shipped_at' => $this->dispute->return_shipped_at,
                    'proof_photo_url' => $this->dispute->return_proof_photo_path
                        ? self::signedUrl('files.return-proof', ['dispute' => $this->dispute->id])
                        : null,
                ] : null,
                'return_problem' => $this->dispute->return_problem,
                // Police hold: the admin waits for both parties' police reports / results (money stays held)
                'police_hold' => $this->dispute->police_hold_at ? [
                    'since' => $this->dispute->police_hold_at,
                    'note' => $this->dispute->police_hold_note,
                    'uploads' => $this->dispute->policeReports->map(fn ($p) => [
                        'id' => $p->id,
                        'from' => $p->user_id === $this->buyer_id ? 'buyer' : 'seller',
                        'mine' => $p->user_id === $user->id,
                        'kind' => $p->kind,
                        'report_number' => $p->report_number,
                        'uploaded_at' => $p->created_at,
                        // only my own files: the other side's police documents are for the admin
                        'url' => $p->user_id === $user->id ? self::signedUrl('files.police-report', ['report' => $p->id]) : null,
                    ]),
                ] : null,
                // Admin questions: each party sees only the questions asked to them
                'requests' => $this->dispute->evidenceRequests
                    ->where('party', $this->roleOf($user))
                    ->values()
                    ->map(fn ($r) => [
                        'id' => $r->id,
                        'question' => $r->question,
                        'answer' => $r->answer,
                        'asked_at' => $r->created_at,
                        'answered_at' => $r->answered_at,
                    ]),
                'evidence' => $this->dispute->evidence->map(fn ($item) => [
                    'id' => $item->id,
                    'from' => $item->user_id === $this->buyer_id ? 'buyer' : 'seller',
                    'url' => self::signedUrl('files.dispute-evidence', ['evidence' => $item->id]),
                ]),
            ] : null),

            'timeline' => TransactionEventResource::collection($this->whenLoaded('events')),

            // Ratings for this deal: what I gave the other party, and what they gave me.
            'reviews' => $this->whenLoaded('reviews', fn () => [
                'mine' => $this->reviewArray($this->reviews->firstWhere('reviewer_id', $user->id)),
                'theirs' => $this->reviewArray($this->reviews->firstWhere('reviewee_id', $user->id)),
            ]),

            'accepted_at' => $this->accepted_at,
            'paid_at' => $this->paid_at,
            'shipped_at' => $this->shipped_at,
            'completed_at' => $this->completed_at,
            // After COMPLETED, the admin sends the money to the seller's bank and records it here.
            'seller_payout' => $this->status === 'COMPLETED' ? [
                'status' => $this->seller_paid_at ? 'paid' : 'pending',
                'paid_at' => $this->seller_paid_at,
                'reference' => $this->roleOf($user) === 'seller' ? $this->seller_payout_reference : null,
            ] : null,
            'created_at' => $this->created_at,

            // PDF receipt (signed 60-minute link) once the deal is finished
            'receipt_url' => in_array($this->status, ReceiptController::STATUSES, true)
                ? ReceiptController::signedUrl($this->resource)
                : null,

            // "Police report pack" PDF (signed link for this user only) when the deal was disputed or refunded
            'report_pack_url' => $this->isParty($user) && ReportPackController::isAvailable($this->resource)
                ? ReportPackController::signedUrl($this->resource, $user)
                : null,
        ];
    }
}

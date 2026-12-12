<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Services\Concerns\StoresDisputePhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

/**
 * Refund after return (DESIGN.md section 6): after the admin decides "refund after return" in DisputeService::resolve,
 * the buyer must send the item back before getting the money, so a buyer who lies cannot keep both.
 *
 *   shipReturn          buyer sends the item back, within return_days      RETURN_REQUESTED -> RETURN_SHIPPED
 *   confirmReturn       seller: "item received back"                      RETURN_SHIPPED   -> REFUNDED
 *   reportReturnProblem seller: wrong / different / missing item          RETURN_SHIPPED   -> DISPUTED (admin decides again)
 *   (deals:process-deadlines: not sent back in time -> COMPLETED; seller did not check in time -> REFUNDED)
 */
class ReturnService
{
    use StoresDisputePhotos;

    public function __construct(
        private DealStateMachine $stateMachine,
        private PaymentService $payments,
    ) {}

    /**
     * Buyer sends the item back. RETURN_REQUESTED -> RETURN_SHIPPED
     * The seller then has return_check_days to check it.
     */
    public function shipReturn(Deal $deal, User $buyer, string $courier, string $trackingNumber, UploadedFile $proofPhoto): Deal
    {
        if ($deal->buyer_id !== $buyer->id) {
            throw new BusinessRuleException('Only the buyer can send the item back.', 'NOT_THE_BUYER', 403);
        }
        if ($deal->status !== Deal::STATUS_RETURN_REQUESTED) {
            throw new BusinessRuleException('This deal is not waiting for the item to be sent back.', 'NOT_RETURN_REQUESTED');
        }
        if ($deal->returnDueAt()?->isPast()) {
            throw new BusinessRuleException('The time to send the item back has ended.', 'RETURN_PERIOD_OVER');
        }

        $path = $proofPhoto->store("deals/{$deal->code}/return", 'local');

        try {
            return $this->stateMachine->transition(
                $deal,
                Deal::STATUS_RETURN_SHIPPED,
                $buyer,
                "Item sent back with {$courier}, tracking {$trackingNumber}",
                fn (Deal $locked) => $locked->dispute->forceFill([
                    'return_courier' => $courier,
                    'return_tracking_number' => $trackingNumber,
                    'return_proof_photo_path' => $path,
                    'return_shipped_at' => now(),
                ])->save(),
            );
        } catch (Throwable $e) {
            $this->deleteFiles($path);
            throw $e;
        }
    }

    /** Seller: the item came back as it was sent. RETURN_SHIPPED -> REFUNDED (Stripe refund to the buyer). */
    public function confirmReturn(Deal $deal, User $seller): Deal
    {
        $this->ensureSellerChecking($deal, $seller);

        return $this->payments->refundBuyer($deal, $seller, 'Seller confirmed the item came back');
    }

    /**
     * Seller: the returned item is not right (a different item, wrong serial number, damaged, nothing arrived).
     * RETURN_SHIPPED -> DISPUTED: the dispute opens again and the admin decides refund or release.
     *
     * @param  UploadedFile[]  $photos  up to 5
     */
    public function reportReturnProblem(Deal $deal, User $seller, string $problem, array $photos = []): Deal
    {
        $this->ensureSellerChecking($deal, $seller);

        $paths = $this->storePhotos($deal, $photos);

        try {
            return $this->stateMachine->transition(
                $deal,
                Deal::STATUS_DISPUTED,
                $seller,
                'Problem with the returned item: '.Str::limit($problem, 120),
                function (Deal $locked) use ($seller, $problem, $paths) {
                    $dispute = $locked->dispute;
                    $dispute->forceFill([
                        'status' => Dispute::STATUS_OPEN, // back in the admin's queue
                        'decision' => null,
                        'return_problem' => $problem,
                        'return_problem_at' => now(),
                    ])->save();
                    foreach ($paths as $path) {
                        $dispute->evidence()->create(['user_id' => $seller->id, 'path' => $path]);
                    }
                },
            );
        } catch (Throwable $e) {
            $this->deleteFiles($paths);
            throw $e;
        }
    }

    private function ensureSellerChecking(Deal $deal, User $seller): void
    {
        if ($deal->seller_id !== $seller->id) {
            throw new BusinessRuleException('Only the seller can check the returned item.', 'NOT_THE_SELLER', 403);
        }
        if ($deal->status !== Deal::STATUS_RETURN_SHIPPED) {
            throw new BusinessRuleException('The item has not been sent back yet.', 'NOT_RETURN_SHIPPED');
        }
        if ($deal->returnCheckEndsAt()?->isPast()) {
            throw new BusinessRuleException('The time to check the returned item has ended.', 'RETURN_CHECK_OVER');
        }
    }
}

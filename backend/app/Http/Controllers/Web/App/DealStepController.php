<?php

namespace App\Http\Controllers\Web\App;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Services\DealService;
use App\Services\DisputeService;
use App\Services\PaymentService;
use App\Services\ReturnService;
use App\Services\ReviewService;
use App\Support\DealRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Web app: the steps after payment. Ship, unboxing video, confirm (releases the money), dispute,
 * the "refund after return" steps, and the rating. Same services and rules as the API.
 */
class DealStepController extends Controller
{
    public function __construct(private DealService $deals, private PaymentService $payments) {}

    public function ship(Request $request, Deal $deal): RedirectResponse
    {
        $data = $request->validate(DealRules::ship());
        $serial = isset($data['serial_number']) ? strtoupper(trim($data['serial_number'])) : null;

        $this->deals->ship($deal, $request->user(), $data['courier'], $data['tracking_number'], $request->file('proof_photo'), $serial ?: null);

        return $this->back($deal, 'Marked as shipped. The buyer has been told.');
    }

    /**
     * POST /app/deals/{id}/unboxing - the video recorded in the browser with the camera (no file picker on the page).
     * Browsers record webm (Chrome, Firefox) or mp4 (Safari); the app records mp4.
     */
    public function unboxing(Request $request, Deal $deal): RedirectResponse
    {
        $request->validate(DealRules::unboxing(web: true));

        $this->deals->uploadUnboxingVideo($deal, $request->user(), $request->file('video'));

        return $this->back($deal, 'Unboxing video saved. You can now confirm or report a problem.');
    }

    /**
     * POST /app/deals/{id}/confirm  { password } - buyer: "item received and OK". Releases the money (seller payout pending).
     * The seller can never do this (core rule 6): checked here AND in PaymentService::releaseToSeller.
     */
    public function confirm(Request $request, Deal $deal): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]); // stands in for the app's fingerprint
        $user = $request->user();

        if ($deal->buyer_id !== $user->id) {
            throw new BusinessRuleException('Only the buyer can confirm receipt.', 'NOT_THE_BUYER', 403);
        }
        if ($deal->status !== Deal::STATUS_SHIPPED) {
            throw new BusinessRuleException('You can only confirm after the seller has shipped.', 'NOT_SHIPPED');
        }

        $this->payments->releaseToSeller($deal, $user, 'Buyer confirmed item received and OK');

        return $this->back($deal, 'Payment released. TrustBridge will send the money to the seller\'s bank.');
    }

    public function dispute(Request $request, Deal $deal, DisputeService $disputes): RedirectResponse
    {
        $data = $request->validate(DealRules::dispute());

        $disputes->raise($deal, $request->user(), $data['reason'], $data['description'], $request->file('evidence', []));

        return $this->back($deal, 'Problem reported. The money stays held while the admin looks at it.');
    }

    public function shipReturn(Request $request, Deal $deal, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate(DealRules::shipReturn());

        $returns->shipReturn($deal->load('dispute'), $request->user(), $data['courier'], $data['tracking_number'], $request->file('proof_photo'));

        return $this->back($deal, 'Return parcel recorded. The seller has been told.');
    }

    public function confirmReturn(Request $request, Deal $deal, ReturnService $returns): RedirectResponse
    {
        $returns->confirmReturn($deal->load('dispute'), $request->user());

        return $this->back($deal, 'Return confirmed. The buyer is refunded.');
    }

    public function returnProblem(Request $request, Deal $deal, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate(DealRules::returnProblem());

        $returns->reportReturnProblem($deal->load('dispute'), $request->user(), $data['description'], $request->file('evidence', []));

        return $this->back($deal, 'Problem reported. The admin will decide again.');
    }

    public function review(Request $request, Deal $deal, ReviewService $reviews): RedirectResponse
    {
        $data = $request->validate(DealRules::review());

        $reviews->submit($deal, $request->user(), (int) $data['rating'], $data['comment'] ?? null);

        return $this->back($deal, 'Thank you for your rating.');
    }

    private function back(Deal $deal, string $message): RedirectResponse
    {
        return redirect()->route('app.deals.show', $deal)->with('success', $message);
    }
}

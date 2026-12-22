<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\DealResource;
use App\Models\Deal;
use App\Services\DealService;
use App\Services\DisputeService;
use App\Services\PaymentService;
use App\Services\ReturnService;
use App\Support\DealRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class DealController extends Controller
{
    public const CATEGORIES = DealRules::CATEGORIES;

    public const CONDITIONS = DealRules::CONDITIONS;

    /** What we load whenever we return a full deal. */
    public const DETAIL_RELATIONS = ['seller', 'buyer', 'photos', 'events.actor', 'shipment', 'dispute.evidence', 'dispute.evidenceRequests', 'dispute.policeReports', 'reviews'];

    public function __construct(
        private DealService $deals,
        private PaymentService $payments,
        private DisputeService $disputes,
    ) {}

    /** GET /api/deals?role=buyer|seller - my deals, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['role' => ['nullable', Rule::in(['buyer', 'seller'])]]);
        $user = $request->user();

        $deals = Deal::query()
            ->with(['seller', 'buyer', 'photos', 'shipment']) // shipment: available_actions checks the unboxing video
            ->when($request->input('role') === 'buyer', fn ($q) => $q->where('buyer_id', $user->id))
            ->when($request->input('role') === 'seller', fn ($q) => $q->where('seller_id', $user->id))
            ->when(! $request->filled('role'), fn ($q) => $q->where(
                fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id)
            ))
            ->latest()
            ->paginate(20);

        return DealResource::collection($deals);
    }

    /**
     * POST /api/deals (multipart/form-data)
     * Fields: role (buyer|seller), title, description, category, item_condition, price,
     *         inspection_days, photos[] (0-5 images)
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(DealRules::create());

        $deal = $this->deals->create(
            $request->user(),
            $data['role'],
            collect($data)->except(['role', 'photos'])->all(),
            $request->file('photos', []),
        );

        return (new DealResource($deal->load(self::DETAIL_RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    /** GET /api/deals/{deal} - only the buyer or the seller of this deal. */
    public function show(Request $request, Deal $deal): DealResource
    {
        $this->ensureParty($request, $deal);

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /**
     * GET /api/deals/code/{code} - preview before joining.
     * Anyone verified with the code may see a deal that is still waiting for a second party.
     * Once both roles are taken, only the two parties can see it.
     */
    public function showByCode(Request $request, string $code): DealResource
    {
        $deal = Deal::where('code', strtoupper($code))->first();

        if (! $deal) {
            throw new BusinessRuleException('No deal found with this code.', 'DEAL_NOT_FOUND', 404);
        }

        if ($deal->status !== Deal::STATUS_PENDING_ACCEPTANCE && ! $deal->isParty($request->user())) {
            throw new BusinessRuleException('This deal is no longer open for joining.', 'DEAL_NOT_OPEN');
        }

        // Preview shows parties and photos, but not the timeline.
        return new DealResource($deal->load(['seller', 'buyer', 'photos']));
    }

    /** POST /api/deals/{deal}/accept - join with the code's deal and take the open role. */
    public function accept(Request $request, Deal $deal): DealResource
    {
        $deal = $this->deals->accept($deal, $request->user());

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /** POST /api/deals/{deal}/cancel - optional "reason". */
    public function cancel(Request $request, Deal $deal): DealResource
    {
        $data = $request->validate(DealRules::cancel());

        $deal = $this->deals->cancel($deal, $request->user(), $data['reason'] ?? null);

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /**
     * POST /api/deals/{deal}/pay - buyer only. Returns the Stripe Checkout URL to open.
     *
     * Coming back from that page changes NOTHING (core rule 5). The app shows "waiting for
     * confirmation" and refreshes the deal; only the Stripe webhook marks it FUNDS_HELD.
     */
    public function pay(Request $request, Deal $deal): JsonResponse
    {
        $result = $this->payments->startCheckout(
            $deal,
            $request->user(),
            route('payment.return', ['deal' => $deal->id, 'result' => 'success']),
            route('payment.return', ['deal' => $deal->id, 'result' => 'cancelled']),
        );

        return response()->json([
            'checkout_url' => $result['checkout_url'],
            'deal' => new DealResource($result['deal']->load(self::DETAIL_RELATIONS)),
        ]);
    }

    /** POST /api/deals/{deal}/confirm - buyer says "item received and OK". Releases the money. */
    public function confirm(Request $request, Deal $deal): DealResource
    {
        $user = $request->user();

        // Checked here AND inside PaymentService: the seller can never release (core rule 6).
        if ($deal->buyer_id !== $user->id) {
            throw new BusinessRuleException('Only the buyer can confirm receipt.', 'NOT_THE_BUYER', 403);
        }

        if ($deal->status !== Deal::STATUS_SHIPPED) {
            throw new BusinessRuleException('You can only confirm after the seller has shipped.', 'NOT_SHIPPED');
        }

        $deal = $this->payments->releaseToSeller($deal, $user, 'Buyer confirmed item received and OK');

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /**
     * POST /api/deals/{deal}/unboxing (multipart) - buyer, SHIPPED, within the inspection period.
     * Field: video (mp4 / mov / 3gp, max 60 MB; the app records up to 5 minutes). Needed before confirm / dispute.
     */
    public function unboxing(Request $request, Deal $deal): DealResource
    {
        $request->validate(DealRules::unboxing());

        $deal = $this->deals->uploadUnboxingVideo($deal, $request->user(), $request->file('video'));

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /**
     * POST /api/deals/{deal}/ship (multipart) - seller only, after payment.
     * Fields: courier, tracking_number, proof_photo (image), serial_number (optional: serial no. / IMEI of the item)
     */
    public function ship(Request $request, Deal $deal): DealResource
    {
        $data = $request->validate(DealRules::ship());
        $serial = isset($data['serial_number']) ? strtoupper(trim($data['serial_number'])) : null;

        $deal = $this->deals->ship($deal, $request->user(), $data['courier'], $data['tracking_number'], $request->file('proof_photo'), $serial ?: null);

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /**
     * POST /api/deals/{deal}/return (multipart) - buyer, RETURN_REQUESTED ("refund after return"):
     * the item is sent back. Fields: courier, tracking_number, proof_photo (image)
     */
    public function shipReturn(Request $request, Deal $deal, ReturnService $returns): DealResource
    {
        $data = $request->validate(DealRules::shipReturn());

        $deal = $returns->shipReturn($deal->load('dispute'), $request->user(), $data['courier'], $data['tracking_number'], $request->file('proof_photo'));

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /** POST /api/deals/{deal}/return/received - seller: the item came back, so the buyer is refunded. */
    public function confirmReturn(Request $request, Deal $deal, ReturnService $returns): DealResource
    {
        $deal = $returns->confirmReturn($deal->load('dispute'), $request->user());

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /**
     * POST /api/deals/{deal}/return/problem (multipart) - seller: the returned item is not right.
     * Fields: description, evidence[] (0-5 images). The admin decides again.
     */
    public function returnProblem(Request $request, Deal $deal, ReturnService $returns): DealResource
    {
        $data = $request->validate(DealRules::returnProblem());

        $deal = $returns->reportReturnProblem($deal->load('dispute'), $request->user(), $data['description'], $request->file('evidence', []));

        return new DealResource($deal->load(self::DETAIL_RELATIONS));
    }

    /**
     * POST /api/deals/{deal}/dispute (multipart) - buyer only, SHIPPED, within inspection period.
     * Fields: reason, description, evidence[] (0-5 images)
     */
    public function dispute(Request $request, Deal $deal): DealResource
    {
        $data = $request->validate(DealRules::dispute());

        $this->disputes->raise($deal, $request->user(), $data['reason'], $data['description'], $request->file('evidence', []));

        return new DealResource($deal->fresh()->load(self::DETAIL_RELATIONS));
    }

    private function ensureParty(Request $request, Deal $deal): void
    {
        if (! $deal->isParty($request->user())) {
            throw new BusinessRuleException('You are not part of this deal.', 'NOT_A_PARTY', 403);
        }
    }
}

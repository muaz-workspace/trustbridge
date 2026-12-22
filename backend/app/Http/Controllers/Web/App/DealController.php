<?php

namespace App\Http\Controllers\Web\App;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\DetailRequest;
use App\Services\DealChatService;
use App\Services\DealService;
use App\Services\PaymentService;
use App\Support\DealRules;
use App\Support\WebDeal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Web app: deal list, deal detail, create, join with a code, cancel and pay.
 * Every step goes through the same services as the API, so the state machine and the core rules apply.
 */
class DealController extends Controller
{
    public function __construct(private DealService $deals, private PaymentService $payments) {}

    public function index(Request $request): View
    {
        $role = in_array($request->query('role'), ['buyer', 'seller'], true) ? $request->query('role') : null;
        $user = $request->user();

        $deals = Deal::query()
            ->with(['seller', 'buyer', 'shipment'])
            ->when($role === 'buyer', fn ($q) => $q->where('buyer_id', $user->id))
            ->when($role === 'seller', fn ($q) => $q->where('seller_id', $user->id))
            ->when($role === null, fn ($q) => $q->where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id)))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('app.deals.index', ['deals' => $deals, 'role' => $role, 'user' => $user]);
    }

    /**
     * GET /app/deals/{id}  (?payment=returned|cancelled after Stripe Checkout)
     * Coming back from Stripe changes NOTHING (core rule 5): the page only says "waiting for Stripe";
     * the deal becomes FUNDS_HELD when the verified webhook arrives.
     */
    public function show(Request $request, Deal $deal, DealChatService $chat): View
    {
        $user = $request->user();
        if (! $deal->isParty($user)) {
            throw new BusinessRuleException('You are not part of this deal.', 'NOT_A_PARTY', 403);
        }

        $d = WebDeal::toArray($deal, $request);
        $messages = $d['chat_open'] ? $deal->messages()->with('user')->latest('id')->limit(100)->get()->reverse()->values() : collect();
        if ($d['chat_open']) {
            $chat->markRead($deal, $user);
        }

        return view('app.deals.show', [
            'deal' => $deal,
            'd' => $d,
            'user' => $user,
            'messages' => $messages,
            'canSend' => $chat->canSend($deal, $user),
            'detailRequests' => DetailRequest::where('deal_id', $deal->id)->where('requester_id', $user->id)->latest()->get(),
            'payment' => $request->query('payment'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('app.deals.create', ['user' => $request->user()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(DealRules::create());

        $deal = $this->deals->create(
            $request->user(),
            $data['role'],
            collect($data)->except(['role', 'photos'])->all(),
            $request->file('photos', []),
        );

        return redirect()->route('app.deals.show', $deal)
            ->with('success', "Deal created. Send the code {$deal->code} or the link to the other party.");
    }

    public function joinForm(Request $request): View|RedirectResponse
    {
        if ($request->filled('code')) {
            return redirect()->route('app.join.preview', ['code' => strtoupper(trim((string) $request->query('code')))]);
        }

        return view('app.deals.join');
    }

    /** Preview a deal by its code before joining (same rule as GET /api/deals/code/{code}). */
    public function preview(Request $request, string $code): View
    {
        $deal = Deal::where('code', strtoupper($code))->first();
        if (! $deal) {
            throw new BusinessRuleException('No deal found with this code.', 'DEAL_NOT_FOUND', 404);
        }
        if ($deal->status !== Deal::STATUS_PENDING_ACCEPTANCE && ! $deal->isParty($request->user())) {
            throw new BusinessRuleException('This deal is no longer open for joining.', 'DEAL_NOT_OPEN');
        }

        return view('app.deals.preview', [
            'deal' => $deal,
            'd' => WebDeal::toArray($deal, $request, ['seller', 'buyer', 'photos']),
            'user' => $request->user(),
        ]);
    }

    public function accept(Request $request, Deal $deal): RedirectResponse
    {
        $this->deals->accept($deal, $request->user());

        return redirect()->route('app.deals.show', $deal)->with('success', 'You joined the deal.');
    }

    public function cancel(Request $request, Deal $deal): RedirectResponse
    {
        $data = $request->validate(DealRules::cancel());

        $this->deals->cancel($deal, $request->user(), $data['reason'] ?? null);

        return redirect()->route('app.deals.show', $deal)->with('success', 'The deal is cancelled.');
    }

    /**
     * POST /app/deals/{id}/pay  { password } - buyer only. The password stands in for the app's fingerprint.
     * Sends the browser to Stripe Checkout; Stripe sends it back to the deal page.
     */
    public function pay(Request $request, Deal $deal): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']]);

        $result = $this->payments->startCheckout(
            $deal,
            $request->user(),
            route('app.deals.show', ['deal' => $deal->id, 'payment' => 'returned']),
            route('app.deals.show', ['deal' => $deal->id, 'payment' => 'cancelled']),
        );

        return redirect()->away($result['checkout_url']);
    }
}

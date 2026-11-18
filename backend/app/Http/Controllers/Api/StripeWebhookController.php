<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\StripeEvent;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * POST /api/stripe/webhook - Stripe tells us what happened to a payment.
 *
 * CLAUDE.md core rule 5 - this is the ONLY way a deal becomes FUNDS_HELD:
 *   1. signature check: proves the request really came from Stripe (not someone with curl),
 *   2. duplicate check: the same event id is only processed once (stripe_events table),
 *   3. PaymentService::markPaid checks session id, amount, currency and payment status.
 *
 * Reply 2xx = "got it". If we crash (5xx), Stripe retries later, which is safe because of step 2.
 */
class StripeWebhookController extends Controller
{
    /**
     * Some payment methods (e.g. bank-based ones) finish later: then "completed" arrives with
     * payment_status "unpaid", followed by async_payment_succeeded or async_payment_failed.
     */
    public const HANDLED_EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.expired',
        'checkout.session.async_payment_failed',
    ];

    public function __construct(private PaymentService $payments) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                (string) config('services.stripe.webhook_secret'),
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            Log::warning('Stripe webhook rejected: bad signature or payload.');

            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        if (StripeEvent::where('stripe_event_id', $event->id)->exists()) {
            return response()->json(['status' => 'duplicate, already processed']);
        }

        // Record the event and apply it in ONE transaction: if processing fails, the event is not
        // recorded either, so Stripe's retry will process it properly. The UNIQUE index on
        // stripe_event_id stops two copies arriving at the same moment from both being applied.
        $result = DB::transaction(function () use ($event) {
            StripeEvent::create([
                'stripe_event_id' => $event->id,
                'type' => $event->type,
                'processed_at' => now(),
            ]);

            return $this->handle($event);
        });

        Log::info("Stripe webhook {$event->type} {$event->id}: {$result}");

        return response()->json(['status' => $result]);
    }

    private function handle(Event $event): string
    {
        if (! in_array($event->type, self::HANDLED_EVENTS, true)) {
            return 'ignored: event type not used by TrustBridge';
        }

        $session = $event->data->object;
        $dealId = $session->metadata->deal_id ?? $session->client_reference_id ?? null;
        $deal = $dealId ? Deal::find($dealId) : null;

        if (! $deal) {
            return 'ignored: no matching deal';
        }

        return match ($event->type) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $this->payments->markPaid(
                $deal,
                $session->id,
                (string) $session->payment_status,
                (int) $session->amount_total,
                (string) $session->currency,
                is_string($session->payment_intent) ? $session->payment_intent : null,
            ),
            'checkout.session.expired' => $this->payments->markCheckoutExpired($deal, $session->id, 'Checkout expired without payment'),
            'checkout.session.async_payment_failed' => $this->payments->markCheckoutExpired($deal, $session->id, 'Payment failed'),
        };
    }
}

<?php

namespace Tests\Fakes;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;

/**
 * Stands in for Stripe during tests: no network, and it remembers every call
 * so tests can check what would have been sent to Stripe.
 */
class FakePaymentGateway implements PaymentGateway
{
    public array $checkoutCalls = [];

    public array $refundCalls = [];

    /** session id => status ('open', 'complete', 'expired') */
    public array $sessionStatus = [];

    public bool $failNextCall = false;

    public string $refundStatus = 'succeeded';

    public function createCheckoutSession(Deal $deal, string $successUrl, string $cancelUrl, string $idempotencyKey): array
    {
        $this->maybeFail();
        $id = 'cs_test_'.(count($this->checkoutCalls) + 1);
        $this->checkoutCalls[] = compact('id', 'successUrl', 'cancelUrl', 'idempotencyKey') + ['amount' => $deal->amountInCents()];
        $this->sessionStatus[$id] = 'open';

        return ['id' => $id, 'url' => "https://checkout.stripe.test/{$id}"];
    }

    public function getCheckoutSession(string $sessionId): array
    {
        $status = $this->sessionStatus[$sessionId] ?? 'expired';

        return ['status' => $status, 'url' => $status === 'open' ? "https://checkout.stripe.test/{$sessionId}" : null];
    }

    public function refund(string $paymentIntentId, int $amountInCents, string $idempotencyKey): array
    {
        $this->maybeFail();
        $this->refundCalls[] = compact('paymentIntentId', 'amountInCents', 'idempotencyKey');

        return ['id' => 're_test_'.count($this->refundCalls), 'status' => $this->refundStatus];
    }

    private function maybeFail(): void
    {
        if ($this->failNextCall) {
            $this->failNextCall = false;
            throw new BusinessRuleException('The payment provider could not complete this request.', 'PAYMENT_PROVIDER_ERROR', 502);
        }
    }
}

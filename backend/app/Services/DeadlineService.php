<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use Illuminate\Support\Facades\Log;

/**
 * Time-based rules, run every 15 minutes by `php artisan deals:process-deadlines`:
 *
 *   1. Dispatch deadline: FUNDS_HELD and not shipped within `trustbridge.dispatch_days` of payment
 *      -> full Stripe refund to the buyer (FUNDS_HELD -> REFUNDED)
 *   2. Auto-release: SHIPPED and the inspection period is over with no dispute
 *      -> money released to the seller (SHIPPED -> COMPLETED, seller payout pending)
 *   3. Reminders, 24 hours before 1 and 2 happen (push, sent once per deal):
 *      seller "ship by ...", buyer "inspection ends ..." 
 *
 * Both go through PaymentService -> DealStateMachine (locked row, transaction, timeline event with
 * actor = System). If the buyer disputes or the seller ships at the same moment, the state machine
 * sees the new status and refuses, and we simply skip that deal.
 */
class DeadlineService
{
    /** How long before a deadline the reminder is sent. */
    public const REMINDER_HOURS = 24;

    public function __construct(private PaymentService $payments, private Notifier $notifier) {}

    /** @return array{refunded: int, released: int, failed: int, reminded: int} */
    public function run(): array
    {
        $result = ['refunded' => 0, 'released' => 0, 'failed' => 0, 'reminded' => 0];

        // 1. Seller did not ship in time
        $lateToShip = Deal::where('status', Deal::STATUS_FUNDS_HELD)
            ->where('paid_at', '<=', now()->subDays(config('trustbridge.dispatch_days')))
            ->get();

        foreach ($lateToShip as $deal) {
            $this->attempt($deal, $result, 'refunded', fn () => $this->payments->refundBuyer(
                $deal,
                null,
                'Refunded automatically: the seller did not ship within '.config('trustbridge.dispatch_days').' days of payment',
            ));
        }

        // 2. Buyer did not confirm or dispute in time. (inspection_days differs per deal, so we
        //    filter in PHP; the number of SHIPPED deals is small.)
        $inspectionOver = Deal::where('status', Deal::STATUS_SHIPPED)
            ->whereNotNull('shipped_at')
            ->get()
            ->filter(fn (Deal $deal) => now()->greaterThan($deal->inspectionEndsAt()));

        foreach ($inspectionOver as $deal) {
            $this->attempt($deal, $result, 'released', fn () => $this->payments->autoRelease($deal));
        }

        // 3. Reminders (after 1 and 2, so a deal that was just refunded/released is not reminded)
        $result['reminded'] = $this->sendReminders();

        return $result;
    }

    private function sendReminders(): int
    {
        $sent = 0;
        $soon = now()->addHours(self::REMINDER_HOURS);

        $notShippedYet = Deal::where('status', Deal::STATUS_FUNDS_HELD)->whereNull('ship_reminder_sent_at')->with('seller')->get()
            ->filter(fn (Deal $d) => $d->shipBy()?->between(now(), $soon));
        foreach ($notShippedYet as $deal) {
            $this->notifier->notify($deal->seller, 'Ship within 24 hours',
                "Ship {$deal->title} by {$this->time($deal->shipBy())}, or the buyer is refunded automatically.", ['deal_id' => $deal->id]);
            $deal->forceFill(['ship_reminder_sent_at' => now()])->save();
            $sent++;
        }

        $inspecting = Deal::where('status', Deal::STATUS_SHIPPED)->whereNull('inspection_reminder_sent_at')->with('buyer')->get()
            ->filter(fn (Deal $d) => $d->inspectionEndsAt()?->between(now(), $soon));
        foreach ($inspecting as $deal) {
            $this->notifier->notify($deal->buyer, 'Inspection ends in 24 hours',
                "Confirm {$deal->title} or report a problem by {$this->time($deal->inspectionEndsAt())}. After that the payment is released to the seller.", ['deal_id' => $deal->id]);
            $deal->forceFill(['inspection_reminder_sent_at' => now()])->save();
            $sent++;
        }

        return $sent;
    }

    private function time($at): string
    {
        return $at->timezone('Asia/Kuala_Lumpur')->format('j M, g:i A');
    }

    /** One failing deal (e.g. Stripe is down) must not stop the others; it is retried next run. */
    private function attempt(Deal $deal, array &$result, string $counter, callable $action): void
    {
        try {
            $action();
            $result[$counter]++;
            Log::info("Deadline: deal {$deal->code} {$counter} automatically.");
        } catch (BusinessRuleException $e) {
            // INVALID_TRANSITION etc. = the deal changed meanwhile (shipped / disputed). Not an error.
            if ($e->status >= 500) {
                $result['failed']++;
                Log::error("Deadline: deal {$deal->code} could not be {$counter}: {$e->getMessage()}");
            }
        }
    }
}

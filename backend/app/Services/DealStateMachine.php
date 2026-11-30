<?php

namespace App\Services;

use App\Events\DealStatusChanged;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\TransactionEvent;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * THE ONLY place where a deal's status is allowed to change (CLAUDE.md core rule 4).
 *
 * Every change:
 *   1. runs inside a database transaction,
 *   2. locks the deal row (so two requests at the same time cannot both change it),
 *   3. checks the move is in the TRANSITIONS table below,
 *   4. writes a row to transaction_events (who, from, to, note),
 *   5. announces the change (DealStatusChanged event -> push notifications).
 *
 * This class only answers "is this move allowed from this status?".
 * "Is THIS user allowed to do it?" (buyer vs seller, verified, ...) is checked by DealService.
 */
class DealStateMachine
{
    /** from status => statuses it may move to (DESIGN.md section 4). */
    public const TRANSITIONS = [
        Deal::STATUS_PENDING_ACCEPTANCE => [Deal::STATUS_AWAITING_PAYMENT, Deal::STATUS_CANCELLED],
        Deal::STATUS_AWAITING_PAYMENT => [Deal::STATUS_PAYMENT_PENDING, Deal::STATUS_CANCELLED],
        Deal::STATUS_PAYMENT_PENDING => [Deal::STATUS_FUNDS_HELD, Deal::STATUS_AWAITING_PAYMENT],
        Deal::STATUS_FUNDS_HELD => [Deal::STATUS_SHIPPED, Deal::STATUS_REFUNDED],
        Deal::STATUS_SHIPPED => [Deal::STATUS_COMPLETED, Deal::STATUS_DISPUTED],
        Deal::STATUS_DISPUTED => [Deal::STATUS_COMPLETED, Deal::STATUS_REFUNDED, Deal::STATUS_RETURN_REQUESTED],
        // Refund after return (admin decision): the money stays held while the item goes back.
        Deal::STATUS_RETURN_REQUESTED => [Deal::STATUS_RETURN_SHIPPED, Deal::STATUS_COMPLETED], // buyer sends it / system: not sent in time
        Deal::STATUS_RETURN_SHIPPED => [Deal::STATUS_REFUNDED, Deal::STATUS_DISPUTED],          // arrived (seller or system) / seller: problem
        // COMPLETED, REFUNDED, CANCELLED are final: no moves out of them.
    ];

    public function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * (new) -> PENDING_ACCEPTANCE. Creates the deal and its first timeline event.
     */
    public function create(array $attributes, User $creator): Deal
    {
        return DB::transaction(function () use ($attributes, $creator) {
            $deal = new Deal($attributes);
            $deal->status = Deal::STATUS_PENDING_ACCEPTANCE;
            $deal->save();

            $this->recordEvent($deal, null, Deal::STATUS_PENDING_ACCEPTANCE, $creator, 'Deal created');

            return $deal;
        });
    }

    /**
     * Move a deal to a new status.
     *
     * @param  ?User  $actor  the user who caused it, or null for the system / Stripe webhook
     * @param  ?Closure(Deal): void  $changes  extra changes made on the LOCKED deal before saving,
     *                                         e.g. filling buyer_id when someone joins. It may throw
     *                                         to stop the transition (nothing is saved then).
     * @return Deal the updated deal (a fresh copy, read under the lock)
     */
    public function transition(Deal $deal, string $to, ?User $actor, ?string $note = null, ?Closure $changes = null): Deal
    {
        return DB::transaction(function () use ($deal, $to, $actor, $note, $changes) {
            // Re-read the deal and lock its row until this transaction ends.
            $locked = Deal::whereKey($deal->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $this->canTransition($from, $to)) {
                throw new BusinessRuleException(
                    "This deal cannot move from {$from} to {$to}.",
                    'INVALID_TRANSITION',
                );
            }

            if ($changes) {
                $changes($locked);
            }

            $locked->status = $to;
            $this->stampTime($locked, $from, $to);
            $locked->save();

            $this->recordEvent($locked, $from, $to, $actor, $note);

            // Push notifications etc. Runs only after the transaction is committed (see the event class).
            DealStatusChanged::dispatch($locked, $from, $to, $actor);

            return $locked;
        });
    }

    /**
     * Record something important that happened WITHOUT a status change (e.g. the buyer uploaded the
     * unboxing video), as a timeline row from = to = the current status. Same lock as transition(), so
     * $check sees the deal as it really is now and can refuse (throw) if the deal moved on meanwhile.
     * No DealStatusChanged event: the status did not change.
     *
     * @param  Closure(Deal): void  $check  runs on the LOCKED deal before the row is written; may throw
     */
    public function record(Deal $deal, ?User $actor, string $note, Closure $check): Deal
    {
        return DB::transaction(function () use ($deal, $actor, $note, $check) {
            $locked = Deal::whereKey($deal->id)->lockForUpdate()->firstOrFail();
            $check($locked);
            $this->recordEvent($locked, $locked->status, $locked->status, $actor, $note);

            return $locked;
        });
    }

    /** Fill the matching *_at column for important moments. */
    private function stampTime(Deal $deal, string $from, string $to): void
    {
        match (true) {
            $from === Deal::STATUS_PENDING_ACCEPTANCE && $to === Deal::STATUS_AWAITING_PAYMENT => $deal->accepted_at = now(),
            $to === Deal::STATUS_FUNDS_HELD => $deal->paid_at = now(),
            $to === Deal::STATUS_SHIPPED => $deal->shipped_at = now(),
            $to === Deal::STATUS_COMPLETED => $deal->completed_at = now(),
            default => null,
        };
    }

    private function recordEvent(Deal $deal, ?string $from, string $to, ?User $actor, ?string $note): void
    {
        TransactionEvent::create([
            'deal_id' => $deal->id,
            'actor_id' => $actor?->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
        ]);
    }
}

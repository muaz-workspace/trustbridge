<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\User;
use App\Services\DealStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Checks the transition table itself: every allowed move works and is logged,
 * every other move is refused and changes nothing.
 */
class DealStateMachineTest extends TestCase
{
    use RefreshDatabase;

    private const ALL_STATUSES = [
        Deal::STATUS_PENDING_ACCEPTANCE, Deal::STATUS_AWAITING_PAYMENT, Deal::STATUS_PAYMENT_PENDING,
        Deal::STATUS_FUNDS_HELD, Deal::STATUS_SHIPPED, Deal::STATUS_COMPLETED,
        Deal::STATUS_DISPUTED, Deal::STATUS_REFUNDED, Deal::STATUS_CANCELLED,
        Deal::STATUS_RETURN_REQUESTED, Deal::STATUS_RETURN_SHIPPED,
    ];

    /** The 17 allowed moves from CLAUDE.md, written out by hand (not copied from the class). */
    public static function allowedMoves(): array
    {
        return [
            ['PENDING_ACCEPTANCE', 'AWAITING_PAYMENT'],
            ['PENDING_ACCEPTANCE', 'CANCELLED'],
            ['AWAITING_PAYMENT', 'CANCELLED'],
            ['AWAITING_PAYMENT', 'PAYMENT_PENDING'],
            ['PAYMENT_PENDING', 'FUNDS_HELD'],
            ['PAYMENT_PENDING', 'AWAITING_PAYMENT'],
            ['FUNDS_HELD', 'SHIPPED'],
            ['FUNDS_HELD', 'REFUNDED'],
            ['SHIPPED', 'COMPLETED'],
            ['SHIPPED', 'DISPUTED'],
            ['DISPUTED', 'COMPLETED'],
            ['DISPUTED', 'REFUNDED'],
            // Refund after return
            ['DISPUTED', 'RETURN_REQUESTED'],
            ['RETURN_REQUESTED', 'RETURN_SHIPPED'],
            ['RETURN_REQUESTED', 'COMPLETED'],
            ['RETURN_SHIPPED', 'REFUNDED'],
            ['RETURN_SHIPPED', 'DISPUTED'],
        ];
    }

    /** Every (from, to) pair that is NOT in the list above. */
    public static function forbiddenMoves(): array
    {
        $allowed = array_map(fn ($m) => implode('>', $m), self::allowedMoves());
        $moves = [];

        foreach (self::ALL_STATUSES as $from) {
            foreach (self::ALL_STATUSES as $to) {
                if (! in_array("{$from}>{$to}", $allowed, true)) {
                    $moves["{$from} -> {$to}"] = [$from, $to];
                }
            }
        }

        return $moves;
    }

    #[DataProvider('allowedMoves')]
    public function test_allowed_move_changes_status_and_writes_event(string $from, string $to): void
    {
        $deal = Deal::factory()->withBuyer($from)->create();
        $actor = $deal->buyer;

        $updated = app(DealStateMachine::class)->transition($deal, $to, $actor, 'test note');

        $this->assertSame($to, $updated->status);
        $this->assertSame($to, $deal->fresh()->status);
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id,
            'actor_id' => $actor->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => 'test note',
        ]);
    }

    #[DataProvider('forbiddenMoves')]
    public function test_forbidden_move_is_refused_and_changes_nothing(string $from, string $to): void
    {
        $deal = Deal::factory()->withBuyer($from)->create();

        try {
            app(DealStateMachine::class)->transition($deal, $to, $deal->buyer);
            $this->fail("Move {$from} -> {$to} should have been refused.");
        } catch (BusinessRuleException $e) {
            $this->assertSame('INVALID_TRANSITION', $e->errorCode);
        }

        $this->assertSame($from, $deal->fresh()->status);
        $this->assertDatabaseCount('transaction_events', 0);
    }

    public function test_final_states_have_no_way_out(): void
    {
        $machine = app(DealStateMachine::class);

        foreach (Deal::FINAL_STATUSES as $final) {
            foreach (self::ALL_STATUSES as $to) {
                $this->assertFalse($machine->canTransition($final, $to), "{$final} -> {$to}");
            }
        }
    }

    public function test_null_actor_is_logged_as_system(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_PAYMENT_PENDING)->create();

        app(DealStateMachine::class)->transition($deal, Deal::STATUS_FUNDS_HELD, null, 'Stripe webhook');

        $this->assertDatabaseHas('transaction_events', ['deal_id' => $deal->id, 'actor_id' => null]);
        $this->assertNotNull($deal->fresh()->paid_at);
    }

    public function test_failed_extra_check_rolls_everything_back(): void
    {
        $deal = Deal::factory()->create();

        try {
            app(DealStateMachine::class)->transition(
                $deal, Deal::STATUS_AWAITING_PAYMENT, null, null,
                function (Deal $locked) {
                    $locked->buyer_id = User::factory()->create()->id;
                    throw new BusinessRuleException('nope', 'TEST');
                },
            );
        } catch (BusinessRuleException) {
            // expected
        }

        $fresh = $deal->fresh();
        $this->assertSame(Deal::STATUS_PENDING_ACCEPTANCE, $fresh->status);
        $this->assertNull($fresh->buyer_id);
        $this->assertDatabaseCount('transaction_events', 0);
    }
}

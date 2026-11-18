<?php

namespace Database\Factories;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Fake deals for tests. Default: created by a verified seller (with bank details),
 * waiting for a buyer to join.
 *
 * Note: factories may set "status" directly. The real app never does that;
 * it always goes through DealStateMachine.
 *
 * @extends Factory<Deal>
 */
class DealFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(Str::random(6)),
            'creator_id' => fn () => User::factory()->verified()->withPayout()->create()->id,
            'seller_id' => fn (array $attributes) => $attributes['creator_id'],
            'buyer_id' => null,
            'title' => 'Sony A7 III body',
            'description' => 'Used, shutter count 12k.',
            'category' => 'camera',
            'item_condition' => 'good',
            'price' => 4500.00,
            'inspection_days' => 3,
            'status' => Deal::STATUS_PENDING_ACCEPTANCE,
        ];
    }

    /** Both parties present, deal at the given status. */
    public function withBuyer(string $status = Deal::STATUS_AWAITING_PAYMENT): static
    {
        return $this->state(fn () => [
            'buyer_id' => User::factory()->verified(),
            'status' => $status,
            'accepted_at' => now(),
        ]);
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}

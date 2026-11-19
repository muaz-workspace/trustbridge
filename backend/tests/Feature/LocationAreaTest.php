<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\User;
use App\Services\AreaResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Location from GPS: the phone sends coordinates once, the server turns them into "Town, State"
 * (AreaResolver) and saves only that text. The user cannot type the area.
 */
class LocationAreaTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolver_turns_gps_into_town_and_state(): void
    {
        $r = new AreaResolver;

        $this->assertSame('Kajang, Selangor', $r->resolve(2.9927, 101.7909));
        $this->assertSame('Shah Alam, Selangor', $r->resolve(3.0738, 101.5183));
        $this->assertSame('George Town, Pulau Pinang', $r->resolve(5.4141, 100.3288));
        $this->assertSame('Kuching, Sarawak', $r->resolve(1.5533, 110.3592));
        $this->assertSame('Putrajaya', $r->resolve(2.9264, 101.6964));   // town = state: not repeated
        $this->assertSame('Sarawak', $r->resolve(2.5, 114.0));             // no town within 30 km: state only
        $this->assertNull($r->resolve(1.3521, 103.8198));                  // Singapore is not Johor
    }

    public function test_user_sends_gps_and_only_the_area_text_is_saved(): void
    {
        $user = User::factory()->verified()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/me/location', ['latitude' => 2.9927, 'longitude' => 101.7909])
            ->assertOk()
            ->assertJsonPath('data.location_area', 'Kajang, Selangor');

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->location_updated_at);
        // No coordinates anywhere on the user row
        $this->assertStringNotContainsString('101.79', json_encode($fresh->getAttributes()));

        $this->deleteJson('/api/me/location')->assertOk()->assertJsonPath('data.location_area', null);
        $this->assertNull($user->fresh()->location_area);
    }

    public function test_typed_area_and_bad_positions_are_rejected(): void
    {
        Sanctum::actingAs(User::factory()->create());

        // The old free-text way no longer works
        $this->putJson('/api/me/location', ['area' => 'Kuala Lumpur'])->assertStatus(422);

        foreach ([
            ['latitude' => 'abc', 'longitude' => 101.5],
            ['latitude' => 37.422, 'longitude' => -122.084],  // emulator default (California): outside the box
            ['latitude' => 13.75, 'longitude' => 100.5],      // Bangkok: outside the Malaysia box
            ['latitude' => 1.3521, 'longitude' => 103.8198],  // Singapore: inside the box, not in Malaysia
        ] as $bad) {
            $this->putJson('/api/me/location', $bad)->assertStatus(422);
        }

        // Outside the box: the same plain message as outside the map, not "must be between 0.5 and 7.6"
        $this->putJson('/api/me/location', ['latitude' => 37.422, 'longitude' => -122.084])
            ->assertStatus(422)->assertJsonPath('message', 'Your location is not in Malaysia.');
    }

    // An emulator starts at its default US location: those failed tries must not use up the 10 saves per hour.
    public function test_failed_tries_outside_malaysia_do_not_use_up_the_saves(): void
    {
        Sanctum::actingAs(User::factory()->create());
        for ($i = 0; $i < 12; $i++) {
            $this->putJson('/api/me/location', ['latitude' => 37.42, 'longitude' => -122.08])->assertStatus(422); // Mountain View
        }

        $this->putJson('/api/me/location', ['latitude' => 2.9927, 'longitude' => 101.7909])
            ->assertOk()->assertJsonPath('data.location_area', 'Kajang, Selangor');
    }

    public function test_only_ten_saved_updates_per_hour(): void
    {
        Sanctum::actingAs(User::factory()->create());
        for ($i = 0; $i < 10; $i++) {
            $this->putJson('/api/me/location', ['latitude' => 2.9927, 'longitude' => 101.7909])->assertOk();
        }
        $this->putJson('/api/me/location', ['latitude' => 2.9927, 'longitude' => 101.7909])->assertStatus(429);
    }

    public function test_other_party_sees_area_on_the_deal_and_profile(): void
    {
        $seller = User::factory()->verified()->withPayout()->create(['location_area' => 'Kajang, Selangor', 'location_updated_at' => now()]);
        $deal = Deal::factory()->withBuyer()->create(['creator_id' => $seller->id, 'seller_id' => $seller->id]);
        Sanctum::actingAs($deal->buyer);

        $this->getJson("/api/deals/{$deal->id}")->assertOk()
            ->assertJsonPath('data.seller.area', 'Kajang, Selangor')
            ->assertJsonStructure(['data' => ['seller' => ['area_updated_at']]]);
        $this->getJson("/api/users/{$seller->id}/profile")->assertOk()->assertJsonPath('data.area', 'Kajang, Selangor');
    }

    // ---------- Mandatory: a fresh GPS location to create or join a deal ----------

    private function dealData(): array
    {
        return ['role' => 'buyer', 'title' => 'Sony A7 IV', 'description' => 'Body only', 'category' => 'camera',
            'item_condition' => 'like_new', 'price' => '6500.00', 'inspection_days' => 3];
    }

    public function test_cannot_create_a_deal_without_a_gps_location(): void
    {
        Sanctum::actingAs(User::factory()->verified()->withoutLocation()->create());

        $this->postJson('/api/deals', $this->dealData())->assertStatus(403)->assertJsonPath('error_code', 'LOCATION_REQUIRED');
        $this->assertDatabaseCount('deals', 0);
    }

    public function test_cannot_create_a_deal_with_an_old_location(): void
    {
        Sanctum::actingAs(User::factory()->verified()->create(['location_updated_at' => now()->subMinutes(121)]));

        $this->postJson('/api/deals', $this->dealData())->assertStatus(403)->assertJsonPath('error_code', 'LOCATION_REQUIRED');
    }

    public function test_detecting_again_allows_creating_the_deal(): void
    {
        Sanctum::actingAs(User::factory()->verified()->withoutLocation()->create());

        $this->putJson('/api/me/location', ['latitude' => 2.9927, 'longitude' => 101.7909])->assertOk();
        $this->postJson('/api/deals', $this->dealData())->assertCreated();
    }

    public function test_cannot_join_a_deal_without_a_fresh_location(): void
    {
        $seller = User::factory()->verified()->withPayout()->create();
        $deal = Deal::factory()->create(['creator_id' => $seller->id, 'seller_id' => $seller->id]);
        $joiner = User::factory()->verified()->create(['location_updated_at' => now()->subDay()]);
        Sanctum::actingAs($joiner);

        $this->postJson("/api/deals/{$deal->id}/accept")->assertStatus(403)->assertJsonPath('error_code', 'LOCATION_REQUIRED');
        $this->assertSame(Deal::STATUS_PENDING_ACCEPTANCE, $deal->fresh()->status);
        $this->assertNull($deal->fresh()->buyer_id);
    }

    public function test_deleted_account_loses_its_area(): void
    {
        $user = User::factory()->create(['location_area' => 'Ipoh, Perak']);
        app(\App\Services\UserDeletionService::class)->delete($user, User::factory()->admin()->create(), 'test');
        $this->assertDatabaseMissing('users', ['location_area' => 'Ipoh, Perak']);
    }
}

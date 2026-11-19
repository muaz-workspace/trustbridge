<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A14 profile: summary, edit phone/name, change password, photo, public trust profile. */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    // ---------- #4 My summary ----------

    public function test_summary_shows_counts_and_money(): void
    {
        $me = User::factory()->verified()->withPayout()->create();
        Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['buyer_id' => $me->id, 'price' => 1000]);       // my money held
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['buyer_id' => $me->id, 'price' => 200]);
        Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['creator_id' => $me->id, 'seller_id' => $me->id, 'price' => 500]);   // waiting for me
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $me->id, 'seller_id' => $me->id, 'price' => 300]); // payout pending
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $me->id, 'seller_id' => $me->id, 'price' => 700, 'seller_paid_at' => now()]);
        Sanctum::actingAs($me);

        $this->getJson('/api/me/summary')->assertOk()->assertExactJson([
            'buying' => 2, 'selling' => 3, 'completed' => 3,
            'held_for_my_purchases' => '1000.00',
            'waiting_to_be_paid_to_me' => '800.00', // 500 shipped + 300 completed but not yet paid out
            'paid_out_to_me' => '700.00',
            'unread_notifications' => 0,
        ]);
    }

    // ---------- #2 Edit phone / name, change password ----------

    public function test_user_changes_phone(): void
    {
        Sanctum::actingAs($user = User::factory()->verified()->create());

        $this->putJson('/api/me', ['phone' => '0198887777'])->assertOk()
            ->assertJsonPath('data.phone', '+60198887777')->assertJsonPath('data.phone_display', '+60 19-888 7777');
        $this->putJson('/api/me', ['phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_name_is_locked_after_verification(): void
    {
        Sanctum::actingAs($verified = User::factory()->verified()->create(['name' => 'Ali Bin Abu']));
        $this->putJson('/api/me', ['phone' => '0123456789', 'name' => 'Someone Else'])
            ->assertForbidden()->assertJsonPath('error_code', 'NAME_LOCKED');
        $this->assertSame('Ali Bin Abu', $verified->fresh()->name);

        Sanctum::actingAs($new = User::factory()->create());
        $this->putJson('/api/me', ['phone' => '0123456789', 'name' => 'Corrected Name'])->assertOk();
        $this->assertSame('Corrected Name', $new->fresh()->name);
    }

    public function test_change_password_logs_out_other_devices(): void
    {
        $user = User::factory()->create(); // password = "password"
        $thisPhone = $user->createToken('this-phone')->plainTextToken;
        $user->createToken('old-phone');
        $user->deviceTokens()->create(['token' => 'old-phone-push']);

        $this->withToken($thisPhone)->putJson('/api/me/password', [
            'current_password' => 'password', 'password' => 'newSecret123', 'password_confirmation' => 'newSecret123',
        ])->assertOk();

        $this->assertTrue(Hash::check('newSecret123', $user->fresh()->password));
        $this->assertSame(['this-phone'], $user->tokens()->pluck('name')->all()); // other device logged out
        $this->assertSame(0, $user->deviceTokens()->count());
    }

    public function test_change_password_needs_the_current_one(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('x')->plainTextToken;

        $this->withToken($token)->putJson('/api/me/password', [
            'current_password' => 'wrong', 'password' => 'newSecret123', 'password_confirmation' => 'newSecret123',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->withToken($token)->putJson('/api/me/password', [
            'current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'nope',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    // ---------- #3 Profile photo ----------

    public function test_upload_replace_and_remove_photo(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($user = User::factory()->create());

        $first = $this->post('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.avatar_url');
        $firstPath = $user->fresh()->avatar_path;
        $this->get($first)->assertOk();                         // signed link works without a token
        $this->get(strtok($first, '?'))->assertForbidden();      // but not without the signature

        $this->post('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('local')->assertMissing($firstPath);      // old photo deleted

        $this->deleteJson('/api/me/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_photo_must_be_an_image(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/me/avatar', ['avatar' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');
    }

    // ---------- #1 Public trust profile ----------

    public function test_party_sees_the_other_persons_trust_profile(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $seller = $deal->seller;
        $deal->reviews()->create(['reviewer_id' => $deal->buyer_id, 'reviewee_id' => $seller->id, 'rating' => 4, 'comment' => 'Good seller']);
        $other = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create(['creator_id' => $seller->id, 'seller_id' => $seller->id]);
        $other->dispute()->create(['raised_by' => $other->buyer_id, 'reason' => 'damaged', 'description' => 'x', 'status' => 'open']);
        Sanctum::actingAs($deal->buyer);

        $this->getJson("/api/users/{$seller->id}/profile")
            ->assertOk()
            ->assertJsonPath('data.name', $seller->name)
            ->assertJsonPath('data.is_verified', true)
            ->assertJsonPath('data.rating.average', 4)
            ->assertJsonPath('data.deals_completed', 1)
            ->assertJsonPath('data.disputes', 1)
            ->assertJsonPath('data.reviews.0.comment', 'Good seller')
            ->assertJsonPath('data.reviews.0.as', 'seller')
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.phone');
    }

    public function test_someone_previewing_an_open_deal_can_see_its_creator(): void
    {
        $open = Deal::factory()->create();
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson("/api/users/{$open->creator_id}/profile")->assertOk();
    }

    public function test_strangers_cannot_browse_profiles(): void
    {
        $stranger = User::factory()->verified()->create();
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $stranger->id, 'seller_id' => $stranger->id]);
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->getJson("/api/users/{$stranger->id}/profile")->assertForbidden()->assertJsonPath('error_code', 'PROFILE_NOT_VISIBLE');
        $this->getJson('/api/users/'.User::factory()->admin()->create()->id.'/profile')->assertForbidden();
    }

    public function test_deal_json_includes_avatar_link_for_parties(): void
    {
        Storage::fake('local');
        $deal = Deal::factory()->withBuyer()->create();
        $deal->seller->forceFill(['avatar_path' => UploadedFile::fake()->image('s.jpg')->store('avatars/1', 'local')])->save();
        Sanctum::actingAs($deal->buyer);

        $url = $this->getJson("/api/deals/{$deal->id}")->json('data.seller.avatar_url');
        $this->assertNotNull($url);
        $this->get($url)->assertOk();
    }
}

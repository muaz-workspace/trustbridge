<?php

namespace Tests\Feature;

use App\Contracts\GoogleTokenVerifier;
use App\Models\Deal;
use App\Models\User;
use App\Services\Auth\GoogleIdentity;
use App\Services\UserDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeGoogleTokenVerifier;
use Tests\TestCase;

/** "Sign in with Google": POST /api/auth/google with the ID token from the app. Google itself is faked. */
class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    private FakeGoogleTokenVerifier $google;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-web-client.apps.googleusercontent.com']);
        $this->google = new FakeGoogleTokenVerifier;
        $this->app->instance(GoogleTokenVerifier::class, $this->google);
    }

    private function googleUser(string $token, string $sub, string $email, bool $verified = true, string $name = 'Nur Aina'): void
    {
        $this->google->accept($token, new GoogleIdentity($sub, $email, $verified, $name));
    }

    public function test_new_google_user_gets_an_account_without_phone(): void
    {
        $this->googleUser('tok-new', 'g-100', 'aina@gmail.com');

        $res = $this->postJson('/api/auth/google', ['id_token' => 'tok-new'])
            ->assertCreated()
            ->assertJsonPath('needs_phone', true)
            ->assertJsonPath('user.name', 'Nur Aina')
            ->assertJsonPath('user.email', 'aina@gmail.com')
            ->assertJsonPath('user.verification_status', 'unverified');

        $this->assertNotEmpty($res->json('token'));
        $user = User::where('email', 'aina@gmail.com')->first();
        $this->assertSame('g-100', $user->google_id);
        $this->assertNull($user->phone);
        $this->assertSame('user', $user->role); // never admin from Google
        $this->assertArrayNotHasKey('google_id', $res->json('user')); // not sent to the app
    }

    public function test_existing_email_is_linked_and_logs_into_the_same_account(): void
    {
        $existing = User::factory()->create(['email' => 'ali@example.com', 'phone' => '0123456789', 'verification_status' => 'verified']);
        $this->googleUser('tok-ali', 'g-200', 'ali@example.com');

        $this->postJson('/api/auth/google', ['id_token' => 'tok-ali'])
            ->assertOk()
            ->assertJsonPath('user.id', $existing->id)
            ->assertJsonPath('user.verification_status', 'verified')
            ->assertJsonPath('needs_phone', false);

        $this->assertSame('g-200', $existing->fresh()->google_id);
        $this->assertSame(1, User::where('email', 'ali@example.com')->count()); // no second account
    }

    public function test_returning_google_user_is_found_by_google_id_even_if_the_email_changed(): void
    {
        $user = User::factory()->create(['email' => 'old@gmail.com', 'phone' => '0123456789']);
        $user->forceFill(['google_id' => 'g-300'])->save();
        $this->googleUser('tok-300', 'g-300', 'new@gmail.com');

        $this->postJson('/api/auth/google', ['id_token' => 'tok-300'])->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_invalid_token_is_refused_and_creates_nothing(): void
    {
        $before = User::count();

        $this->postJson('/api/auth/google', ['id_token' => 'made-up'])
            ->assertStatus(422)->assertJsonValidationErrors('id_token');

        $this->assertSame($before, User::count());
    }

    public function test_unverified_google_email_is_refused(): void
    {
        User::factory()->create(['email' => 'victim@example.com']);
        $this->googleUser('tok-x', 'g-400', 'victim@example.com', verified: false);

        $this->postJson('/api/auth/google', ['id_token' => 'tok-x'])->assertStatus(422);
        $this->assertNull(User::where('email', 'victim@example.com')->first()->google_id); // not linked
    }

    public function test_server_without_client_id_says_it_is_not_set_up(): void
    {
        config(['services.google.client_id' => null]);
        $this->googleUser('tok-new', 'g-100', 'aina@gmail.com');

        $this->postJson('/api/auth/google', ['id_token' => 'tok-new'])
            ->assertStatus(503)->assertJsonPath('code', 'GOOGLE_NOT_CONFIGURED');
    }

    public function test_google_user_can_then_add_the_phone_number(): void
    {
        $this->googleUser('tok-new', 'g-100', 'aina@gmail.com');
        $token = $this->postJson('/api/auth/google', ['id_token' => 'tok-new'])->json('token');

        $this->withToken($token)->putJson('/api/me', ['phone' => '0198765432'])->assertOk();
        $this->assertSame('+60198765432', User::where('email', 'aina@gmail.com')->first()->phone);
    }

    public function test_deleted_user_is_not_found_by_google_anymore(): void
    {
        // Has a finished deal, so the account is anonymised (row kept), not removed.
        $user = User::factory()->create(['email' => 'gone@gmail.com']);
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $user->id, 'seller_id' => $user->id, 'seller_paid_at' => now()]);
        $user->forceFill(['google_id' => 'g-500'])->save();
        $super = User::factory()->create(['role' => 'admin', 'admin_role' => 'super']);
        $this->assertSame('anonymised', app(UserDeletionService::class)->delete($user, $super, 'Asked to delete the account'));

        $this->assertNull($user->fresh()->google_id);
        // Signing in with that Google account again makes a NEW, empty account, never the old one.
        $this->googleUser('tok-500', 'g-500', 'gone@gmail.com');
        $this->postJson('/api/auth/google', ['id_token' => 'tok-500'])->assertCreated();
        $this->assertNotSame($user->id, User::where('google_id', 'g-500')->first()->id);
    }
}

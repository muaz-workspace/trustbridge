<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function validRegisterData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ahmad Test',
            'email' => 'ahmad@example.com',
            'phone' => '0123456789',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ], $overrides);
    }

    public function test_user_can_register_and_gets_a_token(): void
    {
        $response = $this->postJson('/api/register', $this->validRegisterData());

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'verification_status']])
            ->assertJsonPath('user.verification_status', 'unverified')
            ->assertJsonPath('user.account_status', 'active')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('users', ['email' => 'ahmad@example.com', 'role' => 'user']);
    }

    public function test_register_cannot_make_user_admin_or_verified(): void
    {
        $this->postJson('/api/register', $this->validRegisterData([
            'role' => 'admin',
            'verification_status' => 'verified',
        ]))->assertCreated();

        $user = User::where('email', 'ahmad@example.com')->first();
        $this->assertSame('user', $user->role);
        $this->assertSame('unverified', $user->verification_status);
    }

    public function test_register_validates_input(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', $this->validRegisterData([
            'email' => 'taken@example.com',
            'phone' => '12345',
            'password_confirmation' => 'different',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone', 'password']);
    }

    public function test_user_can_login_with_correct_password(): void
    {
        $user = User::factory()->create(['email' => 'ali@example.com']); // password = "password"

        $this->postJson('/api/login', ['email' => 'ali@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user'])
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create(['email' => 'ali@example.com']);

        $this->postJson('/api/login', ['email' => 'ali@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonMissing(['token']);
    }

    public function test_suspended_user_can_still_login(): void
    {
        User::factory()->suspended()->create(['email' => 'bad@example.com']);

        $this->postJson('/api/login', ['email' => 'bad@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.account_status', 'suspended');
    }

    public function test_me_returns_current_user(): void
    {
        $user = User::factory()->verified()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.verification_status', 'verified');
    }

    public function test_me_requires_token(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_without_accept_header_still_returns_401_json(): void
    {
        // The app might forget "Accept: application/json"; we must not crash with a 500.
        $this->get('/api/me')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_logout_deletes_the_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('android')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}

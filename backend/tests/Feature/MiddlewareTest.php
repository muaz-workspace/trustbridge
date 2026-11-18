<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Tests EnsureVerified and EnsureNotSuspended using a fake route that exists
 * only during the test (the real deal routes come in Step 4).
 */
class MiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'not.suspended', 'identity.verified'])
            ->post('/api/_test/protected', fn () => response()->json(['ok' => true]));
    }

    public function test_verified_active_user_passes(): void
    {
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->postJson('/api/_test/protected')->assertOk()->assertJson(['ok' => true]);
    }

    public function test_flagged_but_verified_user_still_passes(): void
    {
        Sanctum::actingAs(User::factory()->verified()->flagged()->create());

        $this->postJson('/api/_test/protected')->assertOk();
    }

    public function test_unverified_user_is_blocked(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/_test/protected')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'NOT_VERIFIED');
    }

    public function test_pending_verification_user_is_blocked(): void
    {
        Sanctum::actingAs(User::factory()->pendingVerification()->create());

        $this->postJson('/api/_test/protected')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'NOT_VERIFIED');
    }

    public function test_suspended_user_is_blocked_even_if_verified(): void
    {
        Sanctum::actingAs(User::factory()->verified()->suspended()->create());

        $this->postJson('/api/_test/protected')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'ACCOUNT_SUSPENDED');
    }

    public function test_guest_gets_401(): void
    {
        $this->postJson('/api/_test/protected')->assertUnauthorized();
    }
}

<?php

namespace Tests\Feature\WebApp;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Web app sign in (one page for users and staff), register, guests sent to the sign in page, location from the browser. */
class WebAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_signs_in_and_sees_home(): void
    {
        $user = User::factory()->verified()->create(['email' => 'ali@example.com']);

        $this->post('/app/login', ['email' => 'ali@example.com', 'password' => 'password'])->assertRedirect('/app');
        $this->assertAuthenticatedAs($user);
        $this->get('/app')->assertOk()->assertSee('Needs your action');
    }

    public function test_wrong_password_is_refused_with_one_message(): void
    {
        User::factory()->create(['email' => 'ali@example.com']);

        $this->from('/app/login')->post('/app/login', ['email' => 'ali@example.com', 'password' => 'nope'])
            ->assertRedirect('/app/login')->assertSessionHasErrors('email');
        $this->post('/app/login', ['email' => 'nobody@example.com', 'password' => 'nope'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_staff_sign_in_on_the_same_page_and_land_in_the_admin_panel(): void
    {
        $staff = User::factory()->reviewer()->create(['email' => 'staff@example.com']);

        $this->post('/app/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($staff);
        $this->get('/admin')->assertOk();
    }

    public function test_user_signing_in_cannot_open_the_admin_panel(): void
    {
        User::factory()->verified()->create(['email' => 'ali@example.com']);

        $this->post('/app/login', ['email' => 'ali@example.com', 'password' => 'password'])->assertRedirect('/app');
        $this->get('/admin')->assertForbidden();
    }

    public function test_staff_signed_in_to_admin_is_sent_back_to_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/app')->assertRedirect('/admin');
    }

    public function test_staff_who_opened_an_admin_page_come_back_to_it_after_signing_in(): void
    {
        User::factory()->finance()->create(['email' => 'finance@example.com']);

        $this->get('/admin/transactions')->assertRedirect(); // guest: off to /admin/login, which sends to /app/login
        $this->get('/admin/login')->assertRedirect('/app/login');
        $this->post('/app/login', ['email' => 'finance@example.com', 'password' => 'password'])
            ->assertRedirect(url('/admin/transactions'));
    }

    public function test_user_who_first_tried_an_admin_page_still_lands_in_the_web_app(): void
    {
        User::factory()->verified()->create(['email' => 'siti@example.com']);

        $this->get('/admin');
        $this->post('/app/login', ['email' => 'siti@example.com', 'password' => 'password'])->assertRedirect('/app');
    }

    public function test_guest_is_sent_to_the_web_sign_in_page(): void
    {
        $this->get('/app/deals')->assertRedirect('/app/login');
    }

    public function test_login_is_throttled(): void
    {
        User::factory()->create(['email' => 'ali@example.com']);
        for ($i = 0; $i < 10; $i++) {
            $this->post('/app/login', ['email' => 'ali@example.com', 'password' => 'wrong']);
        }

        $this->post('/app/login', ['email' => 'ali@example.com', 'password' => 'password'])->assertStatus(429);
    }

    public function test_register_creates_an_unverified_user_and_signs_in(): void
    {
        $this->post('/app/register', [
            'name' => 'Siti Aminah', 'email' => 'siti@example.com', 'phone' => '12-345 6789',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect('/app/location');

        $user = User::where('email', 'siti@example.com')->firstOrFail();
        $this->assertSame('+60123456789', $user->phone);
        $this->assertSame(User::VERIFICATION_UNVERIFIED, $user->verification_status);
        $this->assertAuthenticatedAs($user);
    }

    public function test_location_from_the_browser_saves_only_the_area(): void
    {
        $user = User::factory()->withoutLocation()->create();

        $this->actingAs($user)->post('/app/location', ['latitude' => 2.9927, 'longitude' => 101.7909])->assertRedirect();

        $user->refresh();
        $this->assertStringContainsString('Selangor', $user->location_area);
        $this->assertNotNull($user->location_updated_at);
    }

    public function test_location_outside_malaysia_is_refused(): void
    {
        $user = User::factory()->withoutLocation()->create();

        $this->actingAs($user)->from('/app/location')->post('/app/location', ['latitude' => 37.42, 'longitude' => -122.08])
            ->assertSessionHasErrors('latitude');
        $this->assertNull($user->fresh()->location_area);
    }

    public function test_verification_page_points_to_the_app(): void
    {
        $this->actingAs(User::factory()->create())->get('/app/verification')->assertOk()->assertSee('Verify in the app');
    }

    public function test_sign_out_is_in_the_header_and_signs_the_user_out(): void
    {
        $user = User::factory()->create();

        $page = $this->actingAs($user)->get(route('app.home'))->assertOk()->getContent();
        $header = substr($page, strpos($page, '<header'), strpos($page, '</header>') - strpos($page, '<header'));
        $this->assertStringContainsString('Sign out', $header);

        $this->post(route('app.logout'))->assertRedirect();
        $this->assertGuest();
    }
}

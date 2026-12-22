<?php

namespace Tests\Feature\WebApp;

use App\Contracts\GoogleTokenVerifier;
use App\Models\User;
use App\Services\Auth\GoogleIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeGoogleTokenVerifier;
use Tests\TestCase;

/** "Continue with Google" on the web: POST /app/auth/google with the ID token from Google's button. Google is faked. */
class WebGoogleLoginTest extends TestCase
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

    public function test_sign_in_and_register_pages_show_the_google_button_only_when_set_up(): void
    {
        $this->get(route('app.login'))->assertOk()->assertSee('accounts.google.com/gsi/client', false)
            ->assertSee('data-client_id="test-web-client.apps.googleusercontent.com"', false);
        $this->get(route('app.register'))->assertOk()->assertSee('g_id_signin', false);

        config(['services.google.client_id' => null]);
        $this->get(route('app.login'))->assertOk()->assertDontSee('accounts.google.com/gsi/client', false);
    }

    public function test_new_google_account_signs_in_and_must_add_a_phone_first(): void
    {
        $this->google->accept('tok-new', new GoogleIdentity('g-100', 'aina@gmail.com', true, 'Nur Aina'));

        $this->post(route('app.google'), ['credential' => 'tok-new'])->assertRedirect(route('app.home'));
        $user = User::where('email', 'aina@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-100', $user->google_id);
        $this->assertSame('user', $user->role);

        // no phone yet: every web app page sends them to Add phone
        $this->get(route('app.home'))->assertRedirect(route('app.phone'));
        $this->get(route('app.deals.index'))->assertRedirect(route('app.phone'));
        $this->get(route('app.phone'))->assertOk()->assertSee('Add your phone number');

        $this->put(route('app.phone'), ['phone' => '12-345 6789'])->assertRedirect(route('app.location'));
        $this->assertSame('+60123456789', $user->fresh()->phone);
        $this->get(route('app.phone'))->assertRedirect(route('app.home')); // done, the page is not shown again
    }

    public function test_existing_email_is_linked_and_goes_home(): void
    {
        $existing = User::factory()->create(['email' => 'ali@example.com', 'phone' => '0123456789']);
        $this->google->accept('tok-ali', new GoogleIdentity('g-200', 'ali@example.com', true, 'Ali'));

        $this->post(route('app.google'), ['credential' => 'tok-ali'])->assertRedirect(route('app.home'));
        $this->assertAuthenticatedAs($existing);
        $this->assertSame('g-200', $existing->fresh()->google_id);
        $this->get(route('app.home'))->assertOk();
    }

    public function test_staff_with_google_go_to_the_admin_panel(): void
    {
        User::factory()->create(['email' => 'boss@example.com', 'role' => 'admin', 'admin_role' => 'super', 'phone' => '0123456789']);
        $this->google->accept('tok-boss', new GoogleIdentity('g-300', 'boss@example.com', true, 'Boss'));

        $this->post(route('app.google'), ['credential' => 'tok-boss'])->assertRedirect('/admin');
    }

    public function test_a_bad_or_unverified_google_token_does_not_sign_in(): void
    {
        $this->post(route('app.google'), ['credential' => 'forged'])
            ->assertRedirect(route('app.login'))->assertSessionHas('error', 'Google sign-in failed. Please try again.');

        $this->google->accept('tok-unverified', new GoogleIdentity('g-400', 'x@gmail.com', false, 'X'));
        $this->post(route('app.google'), ['credential' => 'tok-unverified'])->assertSessionHas('error');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'x@gmail.com']);
    }

    public function test_google_sign_in_is_refused_when_the_server_is_not_set_up(): void
    {
        config(['services.google.client_id' => null]);
        $this->google->accept('tok-new', new GoogleIdentity('g-100', 'aina@gmail.com', true, 'Nur Aina'));

        $this->post(route('app.google'), ['credential' => 'tok-new'])->assertSessionHas('error');
        $this->assertGuest();
    }
}

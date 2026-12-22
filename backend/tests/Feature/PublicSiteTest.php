<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\SiteController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The public website: home page, demo APK download, and the join / payment pages. */
class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_explains_the_escrow_with_the_configured_days(): void
    {
        Storage::fake('local');
        config(['trustbridge.dispatch_days' => 7]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Pay a stranger. Keep your money safe.')
            ->assertSee('within 7 days')
            ->assertDontSee('Laravel');
    }

    public function test_download_buttons_are_hidden_and_download_is_404_without_the_apk(): void
    {
        Storage::fake('local');

        $this->get('/')->assertOk()->assertDontSee(route('apk.download'));
        $this->get('/download')->assertNotFound();
    }

    public function test_apk_is_offered_and_served_when_the_file_exists(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put(SiteController::APK_PATH, str_repeat('x', 2_000_000));

        $this->get('/')->assertOk()->assertSee(route('apk.download'))->assertSee('2 MB');

        $response = $this->get('/download')->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('TrustBridge-demo.apk', $response->headers->get('Content-Disposition'));
    }

    public function test_join_page_shows_the_code_and_the_app_link_only(): void
    {
        $this->get('/join/abc123')
            ->assertOk()
            ->assertSee('ABC123')
            ->assertSee('trustbridge://join/ABC123')
            ->assertSee('Open in TrustBridge')
            ->assertDontSee('Download the app'); // STP "Share Link Page Leaks No Details": only the code and "Open in TrustBridge"
    }

    public function test_payment_return_page_never_changes_anything(): void
    {
        $this->get('/payment/5/success')->assertOk()->assertSee('Payment submitted')->assertSee('trustbridge://deals/5');
        $this->get('/payment/5/cancelled')->assertOk()->assertSee('No money was taken');
    }

    public function test_staff_sign_in_page_has_the_navy_panel(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Staff sign in')->assertSee('tb-login-aside', false);
    }
}

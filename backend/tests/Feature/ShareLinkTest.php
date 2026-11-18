<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Share link https://<server>/join/ABC123 + Android App Links file. */
class ShareLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_deal_api_returns_share_url(): void
    {
        $seller = User::factory()->verified()->withPayout()->create();
        $deal = Deal::factory()->create(['creator_id' => $seller->id, 'seller_id' => $seller->id, 'code' => 'ABC123']);
        Sanctum::actingAs($seller);

        $this->getJson("/api/deals/{$deal->id}")
            ->assertOk()
            ->assertJsonPath('data.share_url', url('/join/ABC123'));
    }

    public function test_join_page_shows_code_and_app_button_but_no_deal_details(): void
    {
        $deal = Deal::factory()->create(['code' => 'ABC123', 'title' => 'Secret Leica M6']);

        $this->get('/join/abc123') // lower case also works
            ->assertOk()
            ->assertSee('ABC123')
            ->assertSee('trustbridge://join/ABC123', false)
            ->assertDontSee($deal->title);
    }

    public function test_join_page_rejects_bad_codes(): void
    {
        $this->get('/join/ABC')->assertNotFound();
        $this->get('/join/ABC12<')->assertNotFound();
    }

    public function test_assetlinks_lists_the_app_fingerprint(): void
    {
        config(['trustbridge.android_cert_sha256' => ['AA:BB']]);

        $this->getJson('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertJsonPath('0.target.package_name', 'com.trustbridge.app')
            ->assertJsonPath('0.target.sha256_cert_fingerprints', ['AA:BB']);
    }

    public function test_assetlinks_is_empty_without_fingerprint(): void
    {
        config(['trustbridge.android_cert_sha256' => []]);

        $this->getJson('/.well-known/assetlinks.json')->assertOk()->assertExactJson([]);
    }
}

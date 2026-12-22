<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * CORS is closed: no other website may call the API from a browser.
 * (The Android app does not send an Origin header and ignores CORS, so it keeps working.)
 */
class CorsTest extends TestCase
{
    public function test_other_website_is_not_allowed_to_call_the_api(): void
    {
        // The "preflight" check a browser sends before a cross-site POST.
        $response = $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_normal_request_gets_no_cors_permission_for_other_website(): void
    {
        $response = $this->getJson('/api/me', ['Origin' => 'https://evil.example']);

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_app_request_without_origin_still_works(): void
    {
        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])
            ->assertStatus(422); // reached the controller: CORS did not block it
    }
}

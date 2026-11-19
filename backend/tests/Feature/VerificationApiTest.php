<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VerificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local'); // files go to a temporary fake disk during tests
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Abu Bin Ali',
            'ic_number' => '900101145678',
            'liveness_challenge' => 'turn_left,blink',
            'ic_front' => UploadedFile::fake()->image('front.jpg', 800, 500),
            'ic_back' => UploadedFile::fake()->image('back.jpg', 800, 500),
            'face_video' => UploadedFile::fake()->create('face.mp4', 2000, 'video/mp4'),
        ], $overrides);
    }

    public function test_user_can_submit_verification(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->post('/api/verification', $this->payload(), ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('verification_status', 'pending')
            ->assertJsonPath('latest.status', 'pending')
            ->assertJsonPath('latest.ic_number', '******-**-5678')  // masked
            ->assertJsonMissingPath('latest.ic_front_path');       // paths never sent to the app

        $verification = Verification::first();
        $this->assertSame('900101-14-5678', $verification->ic_number); // normalised format
        Storage::disk('local')->assertExists([
            $verification->ic_front_path,
            $verification->ic_back_path,
            $verification->face_video_path,
        ]);
        $this->assertStringStartsWith("verifications/{$user->id}/", $verification->ic_front_path);
        $this->assertSame('pending', $user->fresh()->verification_status);
    }

    public function test_cannot_submit_twice_while_pending(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->post('/api/verification', $this->payload(), ['Accept' => 'application/json'])->assertCreated();

        $this->post('/api/verification', $this->payload(), ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'VERIFICATION_PENDING');

        $this->assertDatabaseCount('verifications', 1);
    }

    public function test_verified_user_cannot_submit_again(): void
    {
        Sanctum::actingAs(User::factory()->verified()->create());

        $this->post('/api/verification', $this->payload(), ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ALREADY_VERIFIED');

        $this->assertEmpty(Storage::disk('local')->allFiles()); // no files saved
    }

    public function test_rejected_user_can_resubmit(): void
    {
        $user = User::factory()->create(['verification_status' => 'rejected']);
        Verification::factory()->for($user)->rejected('Blurry IC')->create();
        Sanctum::actingAs($user);

        $this->post('/api/verification', $this->payload(), ['Accept' => 'application/json'])->assertCreated();

        $this->assertDatabaseCount('verifications', 2); // old rejected one is kept as history
    }

    public function test_suspended_user_cannot_submit(): void
    {
        Sanctum::actingAs(User::factory()->suspended()->create());

        $this->post('/api/verification', $this->payload(), ['Accept' => 'application/json'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'ACCOUNT_SUSPENDED');
    }

    public function test_validation_rejects_bad_input(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/verification', $this->payload([
            'ic_number' => '12345',
            'liveness_challenge' => 'dance',
            'ic_front' => UploadedFile::fake()->create('front.pdf', 100, 'application/pdf'),
            'face_video' => UploadedFile::fake()->image('not-a-video.jpg'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ic_number', 'liveness_challenge', 'ic_front', 'face_video']);
    }

    public function test_requires_login(): void
    {
        $this->post('/api/verification', $this->payload(), ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_show_returns_latest_request_with_reject_reason(): void
    {
        $user = User::factory()->create(['verification_status' => 'rejected']);
        Verification::factory()->for($user)->rejected('IC photo is blurry')->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/verification')
            ->assertOk()
            ->assertJsonPath('verification_status', 'rejected')
            ->assertJsonPath('latest.status', 'rejected')
            ->assertJsonPath('latest.reject_reason', 'IC photo is blurry');
    }

    public function test_show_when_never_submitted(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/verification')
            ->assertOk()
            ->assertJsonPath('verification_status', 'unverified')
            ->assertJsonPath('latest', null);
    }

    // ---------- IC photo check (number read on the phone by ML Kit) ----------

    public function test_number_read_from_the_photo_that_matches_is_stored_encrypted(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->post('/api/verification', $this->payload(['ic_photo_number' => '900101-14-5678']), ['Accept' => 'application/json'])->assertCreated();

        $v = Verification::first();
        $this->assertSame('match', $v->ic_photo_check);
        $this->assertNull($v->ic_photo_problem);
        $raw = \Illuminate\Support\Facades\DB::table('verifications')->value('ic_photo_number');
        $this->assertStringNotContainsString('900101', $raw); // encrypted at rest, like ic_number
    }

    public function test_server_decides_the_mismatch_itself(): void
    {
        Sanctum::actingAs(User::factory()->create());
        // The phone only says what it read; the server compares with the typed 900101145678.
        $this->post('/api/verification', $this->payload(['ic_photo_number' => '880202105555']), ['Accept' => 'application/json'])->assertCreated();

        $v = Verification::first();
        $this->assertSame('mismatch', $v->ic_photo_check);
        $this->assertSame('880202105555', $v->ic_photo_number);
    }

    public function test_unreadable_photo_keeps_the_reason(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->post('/api/verification', $this->payload(['ic_photo_problem' => 'blurry']), ['Accept' => 'application/json'])->assertCreated();

        $v = Verification::first();
        $this->assertSame('unreadable', $v->ic_photo_check);
        $this->assertSame('blurry', $v->ic_photo_problem);
    }

    public function test_unknown_problem_is_refused_and_old_apps_still_work(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->post('/api/verification', $this->payload(['ic_photo_problem' => 'sunny']), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('ic_photo_problem');

        $this->post('/api/verification', $this->payload(), ['Accept' => 'application/json'])->assertCreated(); // no check fields
        $this->assertNull(Verification::first()->ic_photo_check);
    }
}

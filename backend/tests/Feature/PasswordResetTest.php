<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Forgot password with a 6-digit email code (PasswordResetService). */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->verified()->create(['email' => 'ali@example.test']);
    }

    /** Ask for a code and return it (read from the faked email). */
    private function requestCode(string $email = 'ali@example.test'): ?string
    {
        $this->postJson('/api/forgot-password', ['email' => $email])->assertOk();

        $code = null;
        Notification::assertSentTo($this->user, PasswordResetCode::class, function ($n) use (&$code) {
            $code = $n->code;

            return true;
        });

        return $code;
    }

    private function reset(string $code, string $password = 'new-password-1')
    {
        return $this->postJson('/api/reset-password', [
            'email' => 'ali@example.test', 'code' => $code,
            'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    public function test_full_flow_changes_password_and_logs_out_every_phone(): void
    {
        $this->user->createToken('old-phone');
        $code = $this->requestCode();

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertNotSame($code, DB::table('password_reset_tokens')->value('token')); // only the hash is stored

        $this->reset($code)->assertOk();

        $this->assertTrue(Hash::check('new-password-1', $this->user->fresh()->password));
        $this->assertSame(0, $this->user->tokens()->count());                      // logged out everywhere
        $this->assertSame(0, DB::table('password_reset_tokens')->count());         // code used up
        $this->postJson('/api/login', ['email' => 'ali@example.test', 'password' => 'new-password-1'])->assertOk();
        $this->reset($code, 'another-pass-2')->assertStatus(422);                  // single use
    }

    public function test_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        $known = $this->postJson('/api/forgot-password', ['email' => 'ali@example.test'])->json('message');
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'nobody@example.test'])->assertOk()->json('message');

        $this->assertSame($known, $unknown);
        Notification::assertSentTimes(PasswordResetCode::class, 1);
    }

    public function test_five_wrong_codes_kill_the_code(): void
    {
        $code = $this->requestCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->reset($wrong)->assertStatus(422)->assertJsonPath('message', 'The code is wrong. 4 tries left.');
        foreach (range(1, 3) as $i) {
            $this->reset($wrong)->assertStatus(422);
        }
        $this->reset($wrong)->assertStatus(422)->assertJsonPath('message', 'Too many wrong codes. Ask for a new code.');

        $this->reset($code)->assertStatus(422); // even the right code no longer works
        $this->assertFalse(Hash::check('new-password-1', $this->user->fresh()->password));
    }

    public function test_code_expires_after_15_minutes(): void
    {
        $code = $this->requestCode();
        $this->travel(16)->minutes();

        $this->reset($code)->assertStatus(422)->assertJsonPath('error_code', 'INVALID_RESET_CODE');
    }

    public function test_new_code_at_most_once_a_minute_and_new_code_replaces_old(): void
    {
        $first = $this->requestCode();
        $this->postJson('/api/forgot-password', ['email' => 'ali@example.test'])->assertOk();
        Notification::assertSentTimes(PasswordResetCode::class, 1); // second request within a minute: no email

        $this->travel(61)->seconds();
        $this->postJson('/api/forgot-password', ['email' => 'ali@example.test'])->assertOk();
        Notification::assertSentTimes(PasswordResetCode::class, 2);

        if (! Hash::check($first, DB::table('password_reset_tokens')->value('token'))) {
            $this->reset($first)->assertStatus(422); // the old code stopped working
        }
    }

    public function test_validation_and_deleted_accounts(): void
    {
        $this->postJson('/api/reset-password', ['email' => 'ali@example.test', 'code' => '12ab', 'password' => 'short', 'password_confirmation' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors(['code', 'password']);

        $deleted = User::factory()->create(['email' => 'gone@example.test', 'account_deleted_at' => now()]);
        $this->postJson('/api/forgot-password', ['email' => 'gone@example.test'])->assertOk();
        Notification::assertNothingSentTo($deleted);
    }

    public function test_requests_are_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/forgot-password', ['email' => "x{$i}@example.test"])->assertOk();
        }
        $this->postJson('/api/forgot-password', ['email' => 'x6@example.test'])->assertStatus(429);
    }

    public function test_email_contains_the_code(): void
    {
        $code = $this->requestCode();
        $mail = (new PasswordResetCode($code))->toMail($this->user);

        $this->assertStringContainsString($code, $mail->subject);
        $this->assertStringContainsString($code, implode(' ', $mail->introLines));
    }
}

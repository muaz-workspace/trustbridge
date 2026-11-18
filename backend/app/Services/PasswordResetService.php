<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Forgot password for app users, with a 6-digit code sent by email:
 *
 *   1. sendCode(email)          -> code emailed (only its hash is stored, in password_reset_tokens)
 *   2. reset(email, code, pass) -> password changed, logged out on every phone
 *
 * Safety:
 *   - Same answer whether the email exists or not (nobody can use this to find registered emails).
 *   - Code expires after 15 minutes and is single-use.
 *   - 5 wrong codes -> the code is deleted; ask for a new one. (6 digits = 1,000,000 choices, so 5 guesses is safe.)
 *   - A new code at most once a minute per email (no email spam), plus the route throttle per IP.
 */
class PasswordResetService
{
    public const EXPIRES_MINUTES = 15;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    private const TABLE = 'password_reset_tokens';

    public function sendCode(string $email): void
    {
        $user = User::where('email', $email)->first();
        if (! $user || $user->isDeleted()) {
            return; // say nothing: the controller answers the same way
        }

        $existing = DB::table(self::TABLE)->where('email', $user->email)->first();
        if ($existing && now()->diffInSeconds($existing->created_at, absolute: true) < self::RESEND_SECONDS) {
            return; // a code was just sent; do not send another yet
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table(self::TABLE)->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($code), 'attempts' => 0, 'created_at' => now()],
        );

        $user->notify(new PasswordResetCode($code));
    }

    public function reset(string $email, string $code, string $password): void
    {
        $wrong = 'The code is wrong or has expired. Ask for a new code.';

        $row = DB::table(self::TABLE)->where('email', $email)->first();
        $user = User::where('email', $email)->first();
        if (! $row || ! $user || $user->isDeleted()) {
            throw new BusinessRuleException($wrong, 'INVALID_RESET_CODE', 422);
        }

        $expired = now()->diffInMinutes($row->created_at, absolute: true) >= self::EXPIRES_MINUTES;
        if ($expired || $row->attempts >= self::MAX_ATTEMPTS) {
            DB::table(self::TABLE)->where('email', $email)->delete();
            throw new BusinessRuleException($wrong, 'INVALID_RESET_CODE', 422);
        }

        // Wrong code: count it (outside any transaction, so the count is really saved).
        if (! Hash::check($code, $row->token)) {
            DB::table(self::TABLE)->where('email', $email)->increment('attempts');
            $left = self::MAX_ATTEMPTS - $row->attempts - 1;
            if ($left <= 0) {
                DB::table(self::TABLE)->where('email', $email)->delete();
                throw new BusinessRuleException('Too many wrong codes. Ask for a new code.', 'INVALID_RESET_CODE', 422);
            }
            throw new BusinessRuleException("The code is wrong. {$left} tries left.", 'INVALID_RESET_CODE', 422);
        }

        DB::transaction(function () use ($user, $email, $password) {
            $user->password = $password; // hashed by the model cast
            $user->save();

            DB::table(self::TABLE)->where('email', $email)->delete(); // single use
            $user->tokens()->delete();       // logged out on every phone (someone may know the old password)
            $user->deviceTokens()->delete(); // no push to old phones until they log in again
        });
    }
}

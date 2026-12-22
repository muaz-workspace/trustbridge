<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * "Sign in with Google": finds the TrustBridge account for a Google identity, links it, or makes a new one.
 * Used by the app (Api\AuthController::google) and the web (Web\App\AuthController::google), so both behave the same.
 *
 * 1. An account already linked to this Google ID -> that account.
 * 2. Else an account with the same (Google-verified) email -> linked to this Google ID.
 * 3. Else a new account: role user, unverified, active, NO phone (Google gives none; the app / web ask for it next).
 */
class GoogleAccounts
{
    /** @return array{0: User, 1: bool} the user, and true when the account was just created */
    public function findOrCreate(GoogleIdentity $google): array
    {
        $user = User::where('google_id', $google->googleId)->first();
        if ($user) {
            return [$user, false];
        }

        $user = User::where('email', $google->email)->first();
        if ($user) {
            $user->forceFill(['google_id' => $google->googleId])->save(); // link to the existing account

            return [$user, false];
        }

        $user = new User([
            'name' => $google->name !== '' ? $google->name : Str::before($google->email, '@'),
            'email' => $google->email,
            'password' => Str::random(40), // unknown to anyone; "Forgot password" can set a real one
        ]);
        $user->google_id = $google->googleId;
        $user->save();

        return [$user->refresh(), true]; // refresh: DB defaults role user, unverified, active
    }
}

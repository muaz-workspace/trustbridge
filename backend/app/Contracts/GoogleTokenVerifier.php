<?php

namespace App\Contracts;

use App\Services\Auth\GoogleIdentity;

/**
 * Checks a Google ID token sent by the app ("Sign in with Google") and says who it belongs to.
 * The real one asks Google's public keys (GoogleIdTokenVerifier); tests use a fake, so they never call Google.
 */
interface GoogleTokenVerifier
{
    /** The person behind the token, or null if the token is not valid (bad signature, expired, wrong app). */
    public function verify(string $idToken): ?GoogleIdentity;
}

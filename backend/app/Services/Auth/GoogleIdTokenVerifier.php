<?php

namespace App\Services\Auth;

use App\Contracts\GoogleTokenVerifier;
use Google\Auth\AccessToken;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks a Google ID token with the google/auth package (already used for push notifications):
 * signature against Google's public keys, not expired, issued by accounts.google.com, and made for
 * OUR app (audience = our Web client ID, GOOGLE_CLIENT_ID). Anything else -> null.
 */
class GoogleIdTokenVerifier implements GoogleTokenVerifier
{
    public function __construct(private string $clientId) {}

    public function verify(string $idToken): ?GoogleIdentity
    {
        try {
            $payload = (new AccessToken)->verify($idToken, ['audience' => $this->clientId, 'throwException' => true]);
        } catch (Throwable $e) {
            Log::info('Google sign-in: token refused ('.$e->getMessage().')');

            return null;
        }
        if (! is_array($payload) || empty($payload['sub']) || empty($payload['email'])) {
            return null;
        }

        return new GoogleIdentity(
            googleId: (string) $payload['sub'],
            email: strtolower((string) $payload['email']),
            emailVerified: filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            name: (string) ($payload['name'] ?? ''),
        );
    }
}

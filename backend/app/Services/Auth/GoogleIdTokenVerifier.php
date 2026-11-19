<?php

namespace App\Services\Auth;

use App\Contracts\GoogleTokenVerifier;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks a Google ID token (a JWT signed by Google) with the firebase/php-jwt package:
 *   1. signature: made with one of Google's public keys (downloaded from CERTS_URL, cached ~1 hour);
 *   2. not expired (JWT::decode checks "exp");
 *   3. issuer is Google ("iss" = accounts.google.com);
 *   4. made for OUR app ("aud" = our Web client ID, GOOGLE_CLIENT_ID), so a token for another app is refused.
 * Anything wrong -> null, and the reason goes to the log.
 */
class GoogleIdTokenVerifier implements GoogleTokenVerifier
{
    public const CERTS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public function __construct(private string $clientId) {}

    public function verify(string $idToken): ?GoogleIdentity
    {
        try {
            $payload = (array) JWT::decode($idToken, JWK::parseKeySet($this->googleKeys(), 'RS256'));

            if (! in_array($payload['iss'] ?? null, self::ISSUERS, true)) {
                throw new \UnexpectedValueException('wrong issuer');
            }
            if (($payload['aud'] ?? null) !== $this->clientId) {
                throw new \UnexpectedValueException('token is for another app');
            }
            if (empty($payload['sub']) || empty($payload['email'])) {
                throw new \UnexpectedValueException('no account id or email');
            }
        } catch (Throwable $e) {
            Log::info('Google sign-in: token refused ('.$e->getMessage().')');

            return null;
        }

        return new GoogleIdentity(
            googleId: (string) $payload['sub'],
            email: strtolower((string) $payload['email']),
            emailVerified: filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            name: (string) ($payload['name'] ?? ''),
        );
    }

    /** Google's current public keys (JWK set). Google changes them now and then, so they are kept for an hour only. */
    private function googleKeys(): array
    {
        return Cache::remember('google_id_token_keys', now()->addHour(), function () {
            return Http::timeout(10)->get(self::CERTS_URL)->throw()->json();
        });
    }
}

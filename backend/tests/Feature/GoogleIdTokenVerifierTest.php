<?php

namespace Tests\Feature;

use App\Services\Auth\GoogleIdTokenVerifier;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The REAL token check (no fake Google): tokens are signed here with a test RSA key, and that key is served
 * as "Google's public keys" through Http::fake. So signature, expiry, issuer and audience are really checked.
 */
class GoogleIdTokenVerifierTest extends TestCase
{
    private const CLIENT_ID = 'test-web-client.apps.googleusercontent.com';

    private \OpenSSLAsymmetricKey $key;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('google_id_token_keys');
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $rsa = openssl_pkey_get_details($this->key)['rsa'];
        $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
        Http::fake([GoogleIdTokenVerifier::CERTS_URL => Http::response(['keys' => [
            ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'test-key', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])],
        ]])]);
    }

    private function token(array $override = [], ?\OpenSSLAsymmetricKey $signWith = null): string
    {
        $claims = array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'sub' => '1234567890',
            'email' => 'Aina@Gmail.com',
            'email_verified' => true,
            'name' => 'Nur Aina',
            'iat' => time(),
            'exp' => time() + 3600,
        ], $override);

        return JWT::encode($claims, $signWith ?? $this->key, 'RS256', 'test-key');
    }

    private function verify(string $token)
    {
        return (new GoogleIdTokenVerifier(self::CLIENT_ID))->verify($token);
    }

    public function test_good_token_gives_the_google_account(): void
    {
        $who = $this->verify($this->token());

        $this->assertNotNull($who);
        $this->assertSame('1234567890', $who->googleId);
        $this->assertSame('aina@gmail.com', $who->email); // lower case
        $this->assertTrue($who->emailVerified);
        $this->assertSame('Nur Aina', $who->name);
    }

    public function test_token_for_another_app_is_refused(): void
    {
        $this->assertNull($this->verify($this->token(['aud' => 'someone-else.apps.googleusercontent.com'])));
    }

    public function test_token_not_from_google_is_refused(): void
    {
        $this->assertNull($this->verify($this->token(['iss' => 'https://evil.example.com'])));
    }

    public function test_expired_token_is_refused(): void
    {
        $this->assertNull($this->verify($this->token(['iat' => time() - 7200, 'exp' => time() - 3600])));
    }

    public function test_token_signed_with_another_key_is_refused(): void
    {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNull($this->verify($this->token([], $other)));
    }

    public function test_garbage_is_refused(): void
    {
        $this->assertNull($this->verify('not-a-token'));
    }

    public function test_unverified_email_is_reported(): void
    {
        $this->assertFalse($this->verify($this->token(['email_verified' => false]))->emailVerified);
    }
}

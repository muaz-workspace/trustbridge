<?php

namespace Tests\Fakes;

use App\Contracts\GoogleTokenVerifier;
use App\Services\Auth\GoogleIdentity;

/** Test stand-in for Google: a token is valid only if a test registered it with accept(). */
class FakeGoogleTokenVerifier implements GoogleTokenVerifier
{
    /** @var array<string, GoogleIdentity> */
    private array $tokens = [];

    public function accept(string $token, GoogleIdentity $identity): void
    {
        $this->tokens[$token] = $identity;
    }

    public function verify(string $idToken): ?GoogleIdentity
    {
        return $this->tokens[$idToken] ?? null;
    }
}

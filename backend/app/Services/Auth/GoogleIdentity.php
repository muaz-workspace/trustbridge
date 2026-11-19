<?php

namespace App\Services\Auth;

/** What we take from a checked Google ID token. */
final class GoogleIdentity
{
    public function __construct(
        public readonly string $googleId,     // "sub": never changes for this Google account
        public readonly string $email,
        public readonly bool $emailVerified,  // Google confirmed the person owns this email
        public readonly string $name,
    ) {}
}

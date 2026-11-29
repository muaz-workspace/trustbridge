<?php

namespace App\Support;

use Illuminate\Support\Facades\URL;

/**
 * Signed links for private files (deal photos, videos, receipts, IC photos) handed to the app.
 * The link itself is the permission: the 'signed' middleware rejects a link that was changed or has
 * expired, so the app's image loader can open it without the login token. Who receives a link is
 * decided by the caller (e.g. DealResource), not here.
 */
class SignedLink
{
    /** Default lifetime. Sensitive files (IC photo, chat photos) pass a shorter one. */
    public const MINUTES = 60;

    public static function make(string $route, array $parameters, int $minutes = self::MINUTES): string
    {
        return URL::temporarySignedRoute($route, now()->addMinutes($minutes), $parameters);
    }
}

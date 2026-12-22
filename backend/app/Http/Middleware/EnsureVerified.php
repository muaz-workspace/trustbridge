<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks users whose identity is not verified yet.
 * Used on: create deal, join/accept deal, pay (CLAUDE.md core rule 2).
 *
 * Route alias: 'identity.verified' (registered in bootstrap/app.php)
 */
class EnsureVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isVerified()) {
            // Web app (/app/...): back to the page with the message; the API answers JSON.
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return redirect()->route('app.home')->with('error', 'Verify your identity in the TrustBridge app first.');
            }

            return response()->json([
                'message' => 'You must verify your identity before doing this.',
                'error_code' => 'NOT_VERIFIED', // the app can use this to open the Verify Identity screen
            ], 403);
        }

        return $next($request);
    }
}

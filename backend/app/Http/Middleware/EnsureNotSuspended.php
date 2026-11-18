<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks suspended users. They can still log in and view their deals,
 * but cannot create, join or pay (DESIGN.md section 6).
 * Flagged users are NOT blocked here; they only get a warning shown to others.
 *
 * Route alias: 'not.suspended' (registered in bootstrap/app.php)
 */
class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->isSuspended()) {
            return response()->json([
                'message' => 'Your account is suspended. Please contact TrustBridge support.',
                'error_code' => 'ACCOUNT_SUSPENDED',
            ], 403);
        }

        return $next($request);
    }
}

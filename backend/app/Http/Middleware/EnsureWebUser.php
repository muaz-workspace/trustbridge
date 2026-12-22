<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The web app (/app/...) is for buyers and sellers only.
 * The admin panel and the web app share one browser login, so a staff member who is signed in to /admin
 * is sent back there instead of seeing an empty user area. Staff are never a party to a deal.
 *
 * It also sends an account without a phone number to the Add phone page first.
 *
 * Route alias: 'web.user' (registered in bootstrap/app.php)
 */
class EnsureWebUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isAdmin()) {
            return redirect('/admin');
        }
        // A new "Sign in with Google" account has no phone yet (Google gives none). Same as the app's Add phone screen.
        if ($request->user() && blank($request->user()->phone) && ! $request->is('app/phone', 'app/logout')) {
            return redirect()->route('app.phone');
        }

        return $next($request);
    }
}

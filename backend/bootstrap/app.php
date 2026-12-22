<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\EnsureVerified;
use App\Http\Middleware\EnsureWebUser;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Short names for our own middleware, used in routes/api.php
        $middleware->alias([
            'identity.verified' => EnsureVerified::class,
            'not.suspended' => EnsureNotSuspended::class,
            'web.user' => EnsureWebUser::class, // web app: buyers and sellers only, staff go to /admin
        ]);

        // Cloudflare Tunnel (demo): requests arrive from cloudflared on this Mac with
        // "X-Forwarded-Proto: https". Trust that header ONLY from this machine, so Laravel knows
        // the user used HTTPS and builds https:// links (signed photo links, Stripe return URLs).
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Guests: the API answers 401 JSON (no redirect); the web app (/app/...) sends them to its own sign in page;
        // other web pages (admin files) to the Filament admin login.
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('api/*') => null,
            $request->is('app', 'app/*') => route('app.login'),
            default => route('filament.admin.auth.login'),
        });
        // Signed in and opening /app/login: go to the web app home (staff are sent on to /admin by 'web.user').
        $middleware->redirectUsersTo(fn () => route('app.home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // "Only the buyer can pay" etc. are normal answers, not crashes: don't fill the error log.
        $exceptions->dontReport([BusinessRuleException::class]);

        // A missing record (e.g. a deleted deal) must not show Laravel's raw "No query results for model" text.
        // Laravel turns ModelNotFoundException into a NotFoundHttpException first, so we match that one.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') && $e->getPrevious() instanceof ModelNotFoundException) {
                return response()->json(['message' => 'This item no longer exists.'], 404);
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

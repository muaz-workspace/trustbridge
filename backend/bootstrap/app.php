<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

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
            'identity.verified' => \App\Http\Middleware\EnsureVerified::class,
            'not.suspended' => \App\Http\Middleware\EnsureNotSuspended::class,
        ]);

        // Cloudflare Tunnel (demo): requests arrive from cloudflared on this Mac with
        // "X-Forwarded-Proto: https". Trust that header ONLY from this machine, so Laravel knows
        // the user used HTTPS and builds https:// links (signed photo links, Stripe return URLs).
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Guests: the API answers 401 JSON (no redirect, the app has no web login page);
        // web pages send the guest to the Filament admin login.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('filament.admin.auth.login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // "Only the buyer can pay" etc. are normal answers, not crashes: don't fill the error log.
        $exceptions->dontReport([\App\Exceptions\BusinessRuleException::class]);

        // A missing record (e.g. a deleted deal) must not show Laravel's raw "No query results for model" text.
        // Laravel turns ModelNotFoundException into a NotFoundHttpException first, so we match that one.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') && $e->getPrevious() instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                return response()->json(['message' => 'This item no longer exists.'], 404);
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

<?php

use App\Http\Middleware\EnsureCurrentBusiness;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Stripe and Amazon SNS sign their webhooks, so they don't carry a CSRF token. The client's
        // document page reports a view with a plain beacon, which only records that it was opened.
        $middleware->validateCsrfTokens(except: ['stripe/webhook', 'billing/webhook', 'ses/webhook', 'd/*/seen']);

        $middleware->alias([
            'business' => EnsureCurrentBusiness::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

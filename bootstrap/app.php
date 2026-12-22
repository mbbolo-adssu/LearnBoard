<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureTwoFactor;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\RequirePrivacyAcknowledgement;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a hosting proxy (Railway, Render, a load balancer) the real scheme and client IP come in X-Forwarded-* headers
        if (env('TRUST_PROXIES')) {
            $middleware->trustProxies(at: env('TRUST_PROXIES') === '*' ? '*' : array_map('trim', explode(',', (string) env('TRUST_PROXIES'))));
        }
        $middleware->web(append: [EnsureAccountIsActive::class]);
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'twofactor' => EnsureTwoFactor::class,
            'privacy' => RequirePrivacyAcknowledgement::class,
            'offline.sync' => \App\Http\Middleware\OfflineSync::class,
        ]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

// On Vercel only /tmp is writable (api/index.php creates the folders)
if (getenv('VERCEL')) {
    $app->useStoragePath('/tmp/storage');
}

return $app;

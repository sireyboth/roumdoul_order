<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Customers and owners all reach Laravel through the Next.js server (and the
        // platform load balancer), so trust the proxy chain and read the real visitor
        // IP from X-Forwarded-For. Without this every request shares one IP and trips
        // the per-IP sign-in / password-reset limits for everyone.
        $middleware->trustProxies(at: '*');

        // Back office API: /api/office/c/{company}/... (a signed-in owner or manager of that company).
        $middleware->alias([
            'office' => \App\Http\Middleware\OfficeTenant::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API screens show this text to staff and customers: no "No query results for model [...]".
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Not found. It may have been removed, or the link is wrong. Please go back and try again.'], 404);
            }
        });
        // Model rules that refuse a change ("this category belongs to another branch") read as a plain message.
        $exceptions->render(function (\DomainException $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        });
    })->create();

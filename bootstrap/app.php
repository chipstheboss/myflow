<?php

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/store.php',
        apiPrefix: 'boutique',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/connexion');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Laravel's own message contains the saved values, so customer details would reach the logs.
        $exceptions->report(function (QueryException $e): false {
            Log::error('Database error', ['code' => $e->getCode(), 'sql' => $e->getSql()]);

            return false;
        });
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('boutique/*') || $request->expectsJson());
    })->create();

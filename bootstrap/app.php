<?php

use App\Http\Controllers\HealthController;
use App\Http\Middleware\RefuseSellers;
use App\Http\Middleware\ShowSite;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/store.php',
        apiPrefix: 'boutique',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            Route::middleware('api')->group(__DIR__.'/../routes/courier.php');
            Route::middleware('api')->group(__DIR__.'/../routes/whatsapp.php');
            Route::get('/health', HealthController::class);
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only our own web server reaches the app, from a private address. It says who the visitor is, and if HTTPS was used.
        $middleware->trustProxies(at: 'PRIVATE_SUBNETS', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        // Without this, a seller would be sent to the admin's login instead of being refused.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, RefuseSellers::class);
        // And a visitor would be sent to the login instead of seeing the website.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ShowSite::class);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('administration', 'administration/*') ? '/administration/connexion' : '/connexion');
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('administration/*') ? '/administration' : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Laravel's own message contains the saved values, so customer details would reach the logs.
        $exceptions->report(function (QueryException $e): false {
            Log::error('Database error', ['code' => $e->getCode(), 'sql' => $e->getSql()]);

            return false;
        });
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('boutique/*', 'livreur/*', 'whatsapp/*') || $request->expectsJson());
    })->create();

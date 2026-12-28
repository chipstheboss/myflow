<?php

namespace App\Providers;

use App\Http\Middleware\NotBlocked;
use App\Http\Middleware\RefuseSellers;
use App\Support\Tenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Tenant::class);
    }

    public function boot(): void
    {
        // Also checked on each action of a page already open.
        Livewire::addPersistentMiddleware([NotBlocked::class, RefuseSellers::class]);
        Model::shouldBeStrict(! $this->app->isProduction());

        RateLimiter::for('store', fn (Request $request) => Limit::perMinute(120)
            ->by($request->route('publicId').'|'.$request->ip()));
        // Meta writes several times about each message.
        RateLimiter::for('whatsapp', fn (Request $request) => Limit::perMinute(1200)
            ->by($request->route('publicId').'|'.$request->ip()));
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Before "auth:admin": a visitor is asked to log in, but a seller has nothing to do here. */
class RefuseSellers
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Auth::guard('web')->check() && ! Auth::guard('admin')->check(), 403);

        return $next($request);
    }
}

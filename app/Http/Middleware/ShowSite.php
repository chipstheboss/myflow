<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** The same address is the public website for a visitor and the dashboard for a seller. */
class ShowSite
{
    public function handle(Request $request, Closure $next): Response
    {
        return Auth::guard('web')->check() ? $next($request) : response()->view('site.home');
    }
}

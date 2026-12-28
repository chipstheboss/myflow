<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A seller blocked while logged in leaves at the next click. */
class NotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->user()?->blocked_at === null) {
            return $next($request);
        }
        Auth::guard('web')->logout();
        $request->session()->regenerate();

        return redirect()->route('login')->with('blocked', true);
    }
}

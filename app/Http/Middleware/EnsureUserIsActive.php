<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $guard = Auth::guard();
        $hasStaleSession = ! $user
            && $guard instanceof SessionGuard
            && $request->session()->has($guard->getName());

        if (($user && ! $user->is_active) || $hasStaleSession) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with(
                'warning',
                $user ? __('auth.inactive') : __('auth.unavailable')
            );
        }

        return $next($request);
    }
}

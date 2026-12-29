<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectInsecurePwaRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('production') && ! $request->isSecure()) {
            $secureUrl = 'https://'.$request->getHost().$request->getRequestUri();

            return redirect()->away($secureUrl, 308);
        }

        return $next($request);
    }
}

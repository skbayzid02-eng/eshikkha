<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceHttps
{
    /**
     * Redirect non-HTTPS requests to HTTPS whenever HTTPS enforcement is active.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.force_https') && ! $request->secure()) {
            $status = $request->isMethodSafe() ? 301 : 308;

            return redirect()->secure($request->getRequestUri(), $status);
        }

        return $next($request);
    }
}

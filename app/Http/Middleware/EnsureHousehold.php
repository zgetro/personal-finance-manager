<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHousehold
{
    /**
     * Redirect users without a household to the first-run setup wizard.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->household() === null) {
            return redirect()->route('setup');
        }

        return $next($request);
    }
}

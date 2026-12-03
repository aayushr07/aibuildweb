<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StudioAuthMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredPassword = (string) config('services.studio.password', '');

        if ($configuredPassword === '') {
            return $next($request);
        }

        if ($request->session()->get('studio_authenticated') === true) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Admin authentication required.'], 401);
        }

        return redirect()->guest(route('studio.login'));
    }
}

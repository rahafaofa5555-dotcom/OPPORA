<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ExpireIdleSession
{
    public const LAST_ACTIVITY = 'auth.last_activity';

    private const IDLE_SECONDS = 30 * 60;

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        if (! $guard->check()) {
            return $next($request);
        }

        $session = $request->session();
        $lastActivity = $session->get(self::LAST_ACTIVITY);
        $now = now()->getTimestamp();

        if (! is_int($lastActivity) || $now - $lastActivity >= self::IDLE_SECONDS) {
            $guard->logout();
            $session->invalidate();
            $session->regenerateToken();

            return $next($request);
        }

        $response = $next($request);

        if ($response->getStatusCode() < 400 && $guard->check()) {
            $session->put(self::LAST_ACTIVITY, $now);
        }

        return $response;
    }
}

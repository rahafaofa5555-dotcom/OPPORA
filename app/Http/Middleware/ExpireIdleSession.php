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

    public static function remainingSeconds(?int $lastActivity, int $now): int
    {
        return $lastActivity === null ? 0 : max(0, self::IDLE_SECONDS - ($now - $lastActivity));
    }

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        if (! $guard->check()) {
            return $next($request);
        }

        $session = $request->session();
        $lastActivity = $session->get(self::LAST_ACTIVITY);
        $now = now()->getTimestamp();

        if (! is_int($lastActivity) || self::remainingSeconds($lastActivity, $now) === 0) {
            $guard->logout();
            $session->invalidate();
            $session->regenerateToken();

            return $next($request);
        }

        $response = $next($request);

        if (! $request->routeIs('auth.session') && $response->getStatusCode() < 400 && $guard->check()) {
            $session->put(self::LAST_ACTIVITY, $now);
        }

        return $response;
    }
}

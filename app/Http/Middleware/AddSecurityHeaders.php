<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers on every response. A header a route already set
 * (for example the CV download's nosniff) is kept.
 *   - X-Frame-Options / frame-ancestors: no other site can frame OPPORA (clickjacking).
 *   - X-Content-Type-Options: browsers never guess a different content type.
 *   - Referrer-Policy: other sites see only the origin, never page paths or queries.
 *   - Strict-Transport-Security: only on HTTPS requests, so local HTTP keeps working.
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $defaults = [
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];

        if ($request->isSecure()) {
            $defaults['Strict-Transport-Security'] = 'max-age=31536000';
        }

        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        return $response;
    }
}

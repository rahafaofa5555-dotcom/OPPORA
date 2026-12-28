<?php

namespace App\Http\Middleware;

use App\Providers\AppServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Some hosts give the visitor's address in a header of their own. Railway's
 * edge sets X-Real-IP and documents it as the client address, while its
 * X-Forwarded-For is undocumented. When TRUSTED_PROXY_CLIENT_IP_HEADER names
 * such a header and the request comes straight from a trusted proxy, that
 * header becomes the client IP. Otherwise nothing changes.
 */
class UseProxyClientIpHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = trim((string) config('oppora.trusted_proxy_client_ip_header'));
        $proxies = AppServiceProvider::trustedProxies();

        if ($header !== '' && $proxies !== []) {
            $peer = (string) $request->server->get('REMOTE_ADDR');
            $clientIp = trim((string) $request->headers->get($header));

            if (IpUtils::checkIp($peer, $proxies) && filter_var($clientIp, FILTER_VALIDATE_IP) !== false) {
                $request->headers->set('X-Forwarded-For', $clientIp);
            }
        }

        return $next($request);
    }
}

<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /** @var list<string> The proxies trusted by the last configureTrustedProxies() call. */
    private static array $trustedProxies = [];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        self::configureTrustedProxies((string) config('oppora.trusted_proxies'));
        $this->configureRateLimiting();
    }

    /**
     * Trust only the listed proxies, and only for the client IP and protocol.
     * Host, port and prefix headers are never trusted. An empty list trusts nothing.
     */
    public static function configureTrustedProxies(string $proxies): void
    {
        $addresses = array_values(array_filter(array_map('trim', explode(',', $proxies))));

        TrustProxies::flushState();
        self::$trustedProxies = [];

        if ($addresses === [] || in_array('*', $addresses, true) || in_array('**', $addresses, true)) {
            return;
        }

        self::$trustedProxies = $addresses;
        TrustProxies::at($addresses);
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
    }

    /**
     * @return list<string>
     */
    public static function trustedProxies(): array
    {
        return self::$trustedProxies;
    }

    /**
     * Login: limited per email and IP, plus a wider per-IP cap.
     * Registration: limited per IP. Both answer 429 with a readable message.
     */
    private function configureRateLimiting(): void
    {
        $tooManyAttempts = static function (Request $request, array $headers): Response {
            $seconds = (int) ($headers['Retry-After'] ?? 60);
            $message = "Too many attempts. Please wait {$seconds} seconds and try again.";

            return $request->expectsJson()
                ? response()->json(['message' => $message], 429, $headers)
                : response($message, 429, $headers);
        };

        RateLimiter::for('login', function (Request $request) use ($tooManyAttempts) {
            $limits = config('oppora.rate_limits');
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute($limits['login_per_minute'])
                    ->by('login|'.$email.'|'.$request->ip())
                    ->response($tooManyAttempts),
                Limit::perMinute($limits['login_ip_per_minute'])
                    ->by('login-ip|'.$request->ip())
                    ->response($tooManyAttempts),
            ];
        });

        RateLimiter::for('register', function (Request $request) use ($tooManyAttempts) {
            return Limit::perHour(config('oppora.rate_limits.register_per_hour'))
                ->by('register|'.$request->ip())
                ->response($tooManyAttempts);
        });
    }
}

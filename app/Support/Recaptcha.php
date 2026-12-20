<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Google reCAPTCHA v2 ("I'm not a robot" checkbox) on the login and
 * registration forms. It is on only when both keys are set, so development
 * and tests work without Google. The browser's token is always checked
 * here on the server; the checkbox alone proves nothing.
 */
class Recaptcha
{
    public const FIELD = 'g-recaptcha-response';

    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public static function enabled(): bool
    {
        return filled(config('services.recaptcha.site_key')) && filled(config('services.recaptcha.secret_key'));
    }

    public static function siteKey(): ?string
    {
        return self::enabled() ? config('services.recaptcha.site_key') : null;
    }

    /**
     * Validation rules for the token field: none when reCAPTCHA is off.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(?string $ip): array
    {
        if (! self::enabled()) {
            return [];
        }

        return [self::FIELD => [
            'bail',
            'required',
            'string',
            'max:4000',
            function (string $attribute, string $value, \Closure $fail) use ($ip): void {
                if (! self::passes($value, $ip)) {
                    $fail('Please confirm that you are not a robot.');
                }
            },
        ]];
    }

    public static function passes(string $token, ?string $ip): bool
    {
        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => config('services.recaptcha.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (Throwable $e) {
            Log::warning('reCAPTCHA verification could not reach Google.', ['error' => $e->getMessage()]);

            return false; // fail closed: the form asks the visitor to try again
        }

        if (! $response->ok() || $response->json('success') !== true) {
            return false;
        }

        $expectedHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $hostname = $response->json('hostname');

        // Google reports the site the token was solved on; reject tokens from another site.
        return ! app()->isProduction() || ! is_string($expectedHost) || $hostname === $expectedHost;
    }
}

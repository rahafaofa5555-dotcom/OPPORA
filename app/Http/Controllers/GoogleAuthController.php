<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\TextLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/*
 * "Continue with Google". Google confirms who the visitor is; OPPORA still
 * decides what they can do, through the same roles and session as before.
 *   - An existing account with the same verified email signs in.
 *   - A new visitor goes to the registration page, chooses student or company
 *     there, and the account is created without a usable password.
 */
class GoogleAuthController extends Controller
{
    public const PENDING = 'auth.google_pending';

    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(): SymfonyRedirect
    {
        abort_unless(self::enabled(), 404);

        return Socialite::driver('google')->scopes(['openid', 'email', 'profile'])->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        try {
            $google = Socialite::driver('google')->user(); // also checks the OAuth state against the session
        } catch (Throwable $e) {
            Log::notice('Google sign-in was cancelled or failed.', ['error' => class_basename($e)]);

            return redirect()->to('/login?google=failed', 303);
        }

        $email = Str::lower(trim((string) $google->getEmail()));
        $raw = $google->getRaw();
        $verified = ($raw['email_verified'] ?? $raw['verified_email'] ?? false) === true;
        if ($email === '' || ! $verified) {
            return redirect()->to('/login?google=unverified', 303);
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user) {
            $request->session()->forget(self::PENDING);
            Auth::guard('web')->login($user);

            return redirect()->to(AuthenticationController::startSession($request, $user), 303);
        }

        $request->session()->put(self::PENDING, [
            'email' => $email,
            'full_name' => Str::limit(trim((string) $google->getName()), 255, ''),
        ]);

        return redirect()->to('/register?google=1', 303);
    }

    /** What the registration page shows for a pending Google sign-up. */
    public function pending(Request $request): JsonResponse
    {
        $pending = $request->session()->get(self::PENDING);
        abort_unless(is_array($pending), 404);

        return response()->json(['data' => $pending])->header('Cache-Control', 'private, no-store');
    }

    /** Finish a Google sign-up: the email comes from the session, never from the form. */
    public function register(Request $request): JsonResponse
    {
        $pending = $request->session()->get(self::PENDING);
        abort_unless(is_array($pending) && filled($pending['email'] ?? null), 404, 'Start again with Continue with Google.');

        $data = $request->validate([
            'full_name' => ['required', 'string', TextLimits::max('full_name')],
            'role' => ['required', Rule::in(['student', 'company'])],
            'company_name' => ['exclude_unless:role,company', 'required', 'string', TextLimits::max('company_name')],
            'email' => ['missing'],
            'password' => ['missing'],
        ]);

        // No password can sign in to this account: it uses Google only.
        $user = AuthenticationController::createAccount(
            [...$data, 'email' => $pending['email']],
            Hash::make(Str::random(64)),
        );

        $request->session()->forget(self::PENDING);
        Auth::guard('web')->login($user);

        return response()->json([
            'user' => $user->only(['id', 'full_name', 'role']),
            'redirect_to' => AuthenticationController::startSession($request, $user),
        ], 201);
    }
}

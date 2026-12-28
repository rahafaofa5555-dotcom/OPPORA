<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\User;
use App\Support\Recaptcha;
use App\Support\TextLimits;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AuthenticationController extends Controller
{
    /** New passwords only; existing accounts still sign in with what they have. */
    public const MIN_PASSWORD_LENGTH = 8;

    public function session(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user('web')->only(['id', 'full_name', 'role']),
            'expires_in' => ExpireIdleSession::remainingSeconds(
                $request->session()->get(ExpireIdleSession::LAST_ACTIVITY),
                now()->getTimestamp(),
            ),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function register(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', TextLimits::max('full_name')],
            'email' => ['required', 'string', TextLimits::max('email'), 'email', Rule::unique(User::class)],
            'password' => [
                'bail', 'required', 'string', 'min:'.self::MIN_PASSWORD_LENGTH,
                function (string $attribute, string $value, Closure $fail): void {
                    if (! $this->canHashPassword($value)) {
                        $fail('The password cannot be processed by the configured password hasher.');
                    }
                },
            ],
            'role' => ['required', Rule::in(['student', 'company'])],
            'company_name' => ['exclude_unless:role,company', 'required', 'string', TextLimits::max('company_name')],
            ...Recaptcha::rules($request->ip()),
        ]);

        // Only a committed account is signed in: createAccount throws on any failure.
        $user = self::createAccount($data, Hash::make($data['password']));
        Auth::guard('web')->login($user);
        $destination = self::startSession($request, $user);

        return $request->expectsJson()
            ? response()->json([
                'message' => 'Account created.',
                'user' => $user->only(['id', 'full_name', 'role']),
                'redirect_to' => $destination,
            ], 201)
            : redirect()->to($destination, 303);
    }

    public function login(Request $request): JsonResponse|RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', TextLimits::max('email'), 'email'],
            'password' => ['required', 'string'],
            ...Recaptcha::rules($request->ip()),
        ]);
        unset($credentials[Recaptcha::FIELD]);

        $guard = Auth::guard('web');
        if (! $this->canHashPassword($credentials['password']) || ! $guard->attempt($credentials)) {
            return $request->expectsJson()
                ? response()->json(['message' => __('auth.failed')], 401)
                : back()->withErrors(['email' => __('auth.failed')])->withInput($request->only('email'));
        }

        $user = $guard->user();
        $destination = self::startSession($request, $user);

        return $request->expectsJson()
            ? response()->json([
                'user' => $user->only(['id', 'full_name', 'role']),
                'redirect_to' => $destination,
            ])
            : redirect()->to($destination, 303);
    }

    public function logout(Request $request): Response|RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('login', status: 303);
    }

    /**
     * Create the user and their role profile in one transaction.
     *
     * @param  array{full_name: string, email: string, role: string, company_name?: string}  $data
     */
    public static function createAccount(array $data, string $passwordHash): User
    {
        return DB::transaction(function () use ($data, $passwordHash): User {
            try {
                $user = User::create([
                    'full_name' => $data['full_name'],
                    'email' => $data['email'],
                    'password' => $passwordHash,
                    'role' => $data['role'],
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => 'email'])]);
            }

            $profile = $user->role === 'student'
                ? $user->student()->create()
                : $user->company()->create(['name' => $data['company_name']]);

            if (! $profile->exists) {
                throw new RuntimeException('Unable to create the account profile.');
            }

            return $user;
        });
    }

    /** A fresh session ID and idle timer after any sign-in; returns the user's dashboard path. */
    public static function startSession(Request $request, User $user): string
    {
        $request->session()->regenerate();
        $request->session()->put(ExpireIdleSession::LAST_ACTIVITY, now()->getTimestamp());

        return route($user->role.'.dashboard', absolute: false);
    }

    private function canHashPassword(#[\SensitiveParameter] string $password): bool
    {
        if (Hash::getDefaultDriver() !== 'bcrypt') {
            return true;
        }

        $configuredLimit = (int) config('hashing.bcrypt.limit');

        return strlen($password) <= min(72, $configuredLimit ?: 72) && ! str_contains($password, "\0");
    }
}

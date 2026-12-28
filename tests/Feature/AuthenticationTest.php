<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();

        config(['session.driver' => 'database', 'session.lifetime' => 30]);
        $this->withoutVite();
    }

    public function test_student_registration_hashes_the_password_and_creates_an_empty_profile(): void
    {
        $data = $this->studentDetails();
        $this->postJson('/register', $data)
            ->assertCreated()
            ->assertJsonPath('message', 'Account created.')
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('redirect_to', '/student/dashboard')
            ->assertJsonMissingPath('user.password');

        $user = User::firstOrFail();
        $this->assertSame($data['full_name'], $user->full_name);
        $this->assertSame($data['email'], $user->email);
        $this->assertSame('student', $user->role);
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->assertNotSame($data['password'], $user->password);
        $this->assertDatabaseHas('students', ['user_id' => $user->id, 'university' => null, 'major' => null]);
        $this->assertDatabaseEmpty('companies');
        // Registration signs the new user in (automatic login after registration).
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_company_registration_saves_the_company_name_and_leaves_the_other_fields_empty(): void
    {
        $this->postJson('/register', array_replace($this->studentDetails(), [
            'role' => 'company',
            'company_name' => 'Example Studio',
        ]))->assertCreated();

        $user = User::firstOrFail();
        $this->assertSame('company', $user->role);
        $this->assertDatabaseHas('companies', [
            'user_id' => $user->id,
            'name' => 'Example Studio',
            'industry' => null,
            'location' => null,
            'website' => null,
            'description' => null,
        ]);
        $this->assertDatabaseEmpty('students');
    }

    public function test_duplicate_email_is_rejected_across_roles(): void
    {
        $data = $this->studentDetails();
        $this->postJson('/register', $data)->assertCreated();
        $this->signOut(); // the second attempt comes from a guest, as it would in the browser
        $this->postJson('/register', array_replace($data, [
            'role' => 'company',
            'company_name' => 'Example Studio',
        ]))->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseEmpty('companies');
    }

    public function test_required_registration_fields_are_validated(): void
    {
        $this->postJson('/register')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['full_name', 'email', 'password', 'role']);

        $this->assertDatabaseEmpty('users');
    }

    #[DataProvider('invalidRegistrationDetails')]
    public function test_invalid_registration_data_is_rejected(array $overrides, string $field): void
    {
        $this->postJson('/register', array_replace($this->studentDetails(), $overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('users');
    }

    public static function invalidRegistrationDetails(): array
    {
        return [
            'malformed email' => [['email' => 'invalid'], 'email'],
            'invalid role' => [['role' => 'admin'], 'role'],
            'missing company name' => [['role' => 'company'], 'company_name'],
            'long full name' => [['full_name' => str_repeat('a', 256)], 'full_name'],
            'long company name' => [['role' => 'company', 'company_name' => str_repeat('a', 256)], 'company_name'],
            'password exceeds bcrypt byte limit' => [['password' => str_repeat('é', 37)], 'password'],
            'password contains a null byte' => [['password' => "test\0secret"], 'password'],
        ];
    }

    public function test_registration_hashes_input_even_if_it_looks_like_a_bcrypt_hash(): void
    {
        $suppliedPassword = Hash::make('example-password');
        $this->postJson('/register', array_replace($this->studentDetails(), [
            'password' => $suppliedPassword,
        ]))->assertCreated();

        $user = User::firstOrFail();
        $this->assertTrue(Hash::check($suppliedPassword, $user->password));
        $this->assertFalse(Hash::check('example-password', $user->password));
    }

    public function test_registration_rolls_back_when_profile_creation_fails(): void
    {
        Company::creating(fn () => false);
        $this->withoutExceptionHandling();

        try {
            $this->postJson('/register', array_replace($this->studentDetails(), [
                'role' => 'company',
                'company_name' => 'Example Studio',
            ]));
            $this->fail('Expected the canceled profile insert to fail registration.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Unable to create the account profile.', $exception->getMessage());
        }

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('companies');
    }

    #[DataProvider('roles')]
    public function test_login_uses_the_stored_role_and_protects_both_dashboards(string $role, string $otherRole): void
    {
        $user = User::factory()->create(['role' => $role, 'password' => 'test-password']);

        $guestPage = $this->get('/login')->assertOk();
        $guestSession = $this->sessionId($guestPage);
        $guestToken = session()->token();
        $this->continueWith($guestPage);
        $login = $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'test-password',
            'role' => $otherRole,
        ])->assertOk()->assertExactJson([
            'user' => ['id' => $user->id, 'full_name' => $user->full_name, 'role' => $role],
            'redirect_to' => "/$role/dashboard",
        ]);

        $this->assertNotSame($guestSession, $this->sessionId($login));
        $this->assertNotSame($guestToken, session()->token());
        $this->assertDatabaseMissing('sessions', ['id' => $guestSession]);
        $this->assertAuthenticatedAs($user, 'web');

        $this->continueWith($login);
        $ownDashboard = $this->get("/$role/dashboard")->assertOk();
        $this->continueWith($ownDashboard);
        $this->getJson("/$otherRole/dashboard")->assertForbidden();
    }

    public static function roles(): array
    {
        return [
            'student' => ['student', 'company'],
            'company' => ['company', 'student'],
        ];
    }

    public function test_wrong_password_and_unknown_email_return_the_same_error(): void
    {
        $user = User::factory()->create(['password' => 'test-password']);

        $badPassword = $this->postJson('/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertUnauthorized();
        $unknownEmail = $this->postJson('/login', ['email' => 'unknown@example.test', 'password' => 'incorrect'])
            ->assertUnauthorized();

        $badPassword->assertExactJson(['message' => __('auth.failed')]);
        $unknownEmail->assertExactJson($badPassword->json());
        $this->assertGuest('web');
    }

    public function test_guests_cannot_access_dashboards_or_log_out(): void
    {
        $this->get('/student/dashboard')->assertRedirect(route('login'));
        $this->getJson('/company/dashboard')->assertUnauthorized();
        $this->postJson('/logout')->assertUnauthorized();
    }

    public function test_browser_forms_redirect_to_the_existing_login_and_dashboard_paths(): void
    {
        $data = $this->studentDetails();
        $registration = $this->post('/register', $data)->assertStatus(303)->assertRedirect('/student/dashboard');
        $this->continueWith($registration);
        $this->continueWith($this->post('/logout')->assertStatus(303)->assertRedirect(route('login')));

        $credentials = ['email' => $data['email'], 'password' => $data['password']];
        $failedLogin = $this->from('/login')->post('/login', array_replace($credentials, ['password' => 'incorrect']));
        $failedLogin->assertRedirect('/login')->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertNull(session()->getOldInput('password'));
        $this->continueWith($failedLogin);

        $login = $this->post('/login', $credentials)->assertStatus(303)->assertRedirect('/student/dashboard');
        $this->continueWith($login);
        $this->post('/logout')->assertStatus(303)->assertRedirect(route('login'));
    }

    public function test_logout_destroys_the_session_and_rotates_the_csrf_token(): void
    {
        $user = User::factory()->create(['password' => 'test-password']);
        $login = $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password'])->assertOk();
        $activeSession = $this->sessionId($login);
        $activeToken = session()->token();

        $this->continueWith($login);
        $logout = $this->postJson('/logout')->assertNoContent();

        $this->assertGuest('web');
        $this->assertNotSame($activeToken, session()->token());
        $this->assertNotSame($activeSession, $this->sessionId($logout));
        $this->assertDatabaseMissing('sessions', ['id' => $activeSession]);
        $this->continueWith($login);
        $this->getJson('/student/dashboard')->assertUnauthorized();
    }

    public function test_activity_renews_the_session_and_exactly_thirty_idle_minutes_expires_it(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['password' => 'test-password']);
        $credentials = ['email' => $user->email, 'password' => 'test-password'];
        $login = $this->postJson('/login', $credentials)->assertOk();
        $this->continueWith($login);

        $this->travel(29)->minutes();
        $activity = $this->get('/student/dashboard')->assertOk();
        $this->continueWith($activity);

        $this->travel(29)->minutes();
        $moreActivity = $this->get('/student/dashboard')->assertOk();
        $activeSession = $this->sessionId($moreActivity);
        $activeToken = session()->token();
        $this->continueWith($moreActivity);

        $this->travel(30)->minutes();
        $expired = $this->getJson('/student/dashboard')->assertUnauthorized();
        $this->assertGuest('web');
        $this->assertNotSame($activeToken, session()->token());
        $this->assertNotSame($activeSession, $this->sessionId($expired));
        $this->assertDatabaseMissing('sessions', ['id' => $activeSession]);

        $this->continueWith($expired);
        $reauthenticated = $this->postJson('/login', $credentials)->assertOk();
        $this->continueWith($reauthenticated);
        $this->get('/student/dashboard')->assertOk();
    }

    public function test_denied_requests_do_not_extend_the_server_side_timeout(): void
    {
        config(['session.lifetime' => 120]);
        $this->freezeSecond();
        $user = User::factory()->create(['password' => 'test-password']);
        $login = $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password'])->assertOk();
        $this->continueWith($login);

        $this->travel(29)->minutes();
        $denied = $this->getJson('/company/dashboard')->assertForbidden();
        $this->continueWith($denied);

        $this->travel(1)->minutes();
        $this->getJson('/student/dashboard')->assertUnauthorized();
    }

    public function test_session_hydration_returns_only_public_identity_and_does_not_extend_expiration(): void
    {
        $this->freezeSecond();
        $this->getJson('/auth/session')->assertUnauthorized()->assertCookie('XSRF-TOKEN');
        $user = User::factory()->company()->create(['password' => 'test-password']);
        $login = $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password'])->assertOk();
        $this->continueWith($login);

        $this->travel(29)->minutes();
        $hydrated = $this->getJson('/auth/session')->assertOk()->assertExactJson([
            'user' => ['id' => $user->id, 'full_name' => $user->full_name, 'role' => 'company'],
            'expires_in' => 60,
        ]);
        $this->assertStringContainsString('no-store', $hydrated->headers->get('Cache-Control'));
        $this->continueWith($hydrated);

        $this->travel(1)->minutes();
        $this->getJson('/auth/session')->assertUnauthorized();
    }

    public function test_authentication_post_routes_enforce_csrf_outside_laravels_test_bypass(): void
    {
        $this->app->instance('env', 'local');
        $user = User::factory()->create(['password' => 'test-password']);
        $credentials = ['email' => $user->email, 'password' => 'test-password'];
        $guest = $this->get('/login')->assertOk();
        $guestToken = session()->token();
        $this->continueWith($guest);

        $this->postJson('/register', $this->studentDetails())->assertStatus(419);
        $this->postJson('/login', $credentials)->assertStatus(419);
        $login = $this->postJson('/login', $credentials, ['X-CSRF-TOKEN' => $guestToken])->assertOk();
        $freshToken = session()->token();
        $this->continueWith($login);

        $this->postJson('/logout', [], ['X-CSRF-TOKEN' => $guestToken])->assertStatus(419);
        $this->postJson('/logout', [], ['X-CSRF-TOKEN' => $freshToken])->assertNoContent();
    }

    private function studentDetails(): array
    {
        return [
            'full_name' => 'Example Student',
            'email' => 'student@example.test',
            'password' => 'test-password',
            'role' => 'student',
        ];
    }

    private function sessionId(TestResponse $response): string
    {
        return $response->getCookie(config('session.cookie'))->getValue();
    }

    private function continueWith(TestResponse $response): void
    {
        $cookieName = config('session.cookie');
        $this->withCredentials()->withUnencryptedCookie($cookieName, $response->getCookie($cookieName, false)->getValue());

        // Force the next request to load the session from the cookie and database.
        Auth::forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');
    }

    private function signOut(): void
    {
        auth('web')->logout();
        $this->flushSession();
    }
}

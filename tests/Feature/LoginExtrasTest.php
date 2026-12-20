<?php

namespace Tests\Feature;

use App\Http\Controllers\GoogleAuthController;
use App\Models\User;
use App\Support\Recaptcha;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use RuntimeException;
use Tests\TestCase;

/*
 * Separate login and registration pages, the "I'm not a robot" checkbox
 * (reCAPTCHA v2) and "Continue with Google".
 */
class LoginExtrasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
    }

    // reCAPTCHA

    public function test_recaptcha_is_off_without_keys(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('recaptcha-site-key', false);
        $this->postJson('/register', $this->student())->assertCreated();
    }

    public function test_the_page_carries_only_the_public_site_key(): void
    {
        $this->enableRecaptcha();

        $this->get('/login')->assertOk()
            ->assertSee('<meta name="recaptcha-site-key" content="public-site-key">', false)
            ->assertDontSee('private-secret-key');
    }

    public function test_registration_needs_the_checkbox_when_recaptcha_is_on(): void
    {
        $this->enableRecaptcha();
        Http::fake();

        $this->postJson('/register', $this->student())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['g-recaptcha-response']);

        Http::assertNothingSent();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_succeeds_when_google_accepts_the_token(): void
    {
        $this->enableRecaptcha();
        Http::fake(['www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true, 'hostname' => 'localhost'])]);

        $this->postJson('/register', $this->student(['g-recaptcha-response' => 'token-from-widget']))->assertCreated();

        Http::assertSent(fn ($request) => $request['secret'] === 'private-secret-key'
            && $request['response'] === 'token-from-widget');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_rejected_token_blocks_login_without_checking_the_password(): void
    {
        $this->enableRecaptcha();
        Http::fake(['www.google.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);
        $user = User::factory()->create(['password' => 'test-password']);

        $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password', 'g-recaptcha-response' => 'forged'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['g-recaptcha-response']);

        $this->assertGuest('web');
    }

    public function test_login_works_with_an_accepted_token(): void
    {
        $this->enableRecaptcha();
        Http::fake(['www.google.com/*' => Http::response(['success' => true, 'hostname' => 'localhost'])]);
        $user = User::factory()->create(['password' => 'test-password']);

        $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password', 'g-recaptcha-response' => 'ok'])
            ->assertOk();

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_recaptcha_fails_closed_when_google_cannot_be_reached(): void
    {
        $this->enableRecaptcha();
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->postJson('/register', $this->student(['g-recaptcha-response' => 'token']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['g-recaptcha-response']);
    }

    public function test_in_production_a_token_solved_on_another_site_is_rejected(): void
    {
        $this->enableRecaptcha();
        config(['app.url' => 'https://oppora.example.test']);
        Http::fake(['www.google.com/*' => Http::sequence()
            ->push(['success' => true, 'hostname' => 'evil.example.test'])
            ->push(['success' => true, 'hostname' => 'oppora.example.test'])]);

        // Checked directly: in the production environment the test client would also need a CSRF token.
        $this->app['env'] = 'production';
        try {
            $this->assertFalse(Recaptcha::passes('token', '203.0.113.5'));
            $this->assertTrue(Recaptcha::passes('token', '203.0.113.5'));
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    // Continue with Google

    public function test_google_sign_in_is_off_without_credentials(): void
    {
        $this->get('/auth/google/redirect')->assertNotFound();
        $this->get('/auth/google/callback')->assertNotFound();
        $this->get('/login')->assertDontSee('google-sign-in', false);
    }

    public function test_the_button_sends_the_visitor_to_google(): void
    {
        $this->enableGoogle();

        $response = $this->get('/auth/google/redirect')->assertRedirect();

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth', $response->headers->get('Location'));
        $this->assertStringContainsString('state=', $response->headers->get('Location'));
        $this->get('/login')->assertSee('<meta name="google-sign-in" content="enabled">', false);
    }

    public function test_an_existing_account_signs_in_with_its_verified_google_email(): void
    {
        $this->enableGoogle();
        $user = User::factory()->company()->create(['email' => 'Rep@Example.test']);
        $this->fakeGoogleUser('rep@example.test');

        $this->get('/auth/google/callback')->assertRedirect('/company/dashboard');

        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/auth/session')->assertOk()->assertJsonPath('user.role', 'company');
    }

    public function test_an_unverified_google_email_is_refused(): void
    {
        $this->enableGoogle();
        User::factory()->create(['email' => 'victim@example.test']);
        $this->fakeGoogleUser('victim@example.test', verified: false);

        $this->get('/auth/google/callback')->assertRedirect('/login?google=unverified');

        $this->assertGuest('web');
    }

    public function test_a_failed_or_forged_callback_returns_to_login(): void
    {
        $this->enableGoogle();
        Socialite::shouldReceive('driver->user')->andThrow(new RuntimeException('Invalid state'));

        $this->get('/auth/google/callback?state=forged&code=x')->assertRedirect('/login?google=failed');

        $this->assertGuest('web');
    }

    public function test_a_new_google_visitor_chooses_a_role_and_gets_an_account_without_a_password(): void
    {
        $this->enableGoogle();
        $this->fakeGoogleUser('new.student@example.test', name: 'New Student');

        $this->get('/auth/google/callback')->assertRedirect('/register?google=1');
        $this->assertGuest('web');
        $this->getJson('/auth/google/pending')->assertOk()
            ->assertJson(['data' => ['email' => 'new.student@example.test', 'full_name' => 'New Student']]);

        $this->postJson('/register/google', ['full_name' => 'New Student', 'role' => 'student'])
            ->assertCreated()
            ->assertJsonPath('redirect_to', '/student/dashboard');

        $user = User::where('email', 'new.student@example.test')->firstOrFail();
        $this->assertSame('student', $user->role);
        $this->assertNotNull($user->student);
        $this->assertFalse(Hash::check('', $user->password));
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/auth/google/pending')->assertRedirect(); // signed in now, so guest routes redirect
    }

    public function test_google_sign_up_takes_the_email_from_google_not_the_form(): void
    {
        $this->enableGoogle();
        $this->fakeGoogleUser('real@example.test');
        $this->get('/auth/google/callback');

        $this->postJson('/register/google', ['full_name' => 'X', 'role' => 'student', 'email' => 'other@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->postJson('/register/google', ['full_name' => 'X', 'role' => 'company'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_name']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_sign_up_needs_a_google_confirmation_first(): void
    {
        $this->enableGoogle();

        $this->getJson('/auth/google/pending')->assertNotFound();
        $this->postJson('/register/google', ['full_name' => 'X', 'role' => 'student'])->assertNotFound();
    }

    private function enableRecaptcha(): void
    {
        config(['services.recaptcha.site_key' => 'public-site-key', 'services.recaptcha.secret_key' => 'private-secret-key']);
    }

    private function enableGoogle(): void
    {
        config(['services.google.client_id' => 'test-client', 'services.google.client_secret' => 'test-secret']);
        $this->assertTrue(GoogleAuthController::enabled());
    }

    private function fakeGoogleUser(string $email, bool $verified = true, string $name = 'Google Person'): void
    {
        $google = (new GoogleUser)->setRaw(['email' => $email, 'email_verified' => $verified])
            ->map(['id' => '1234567890', 'name' => $name, 'email' => $email]);

        Socialite::shouldReceive('driver->user')->andReturn($google);
    }

    /** @return array<string, string> */
    private function student(array $overrides = []): array
    {
        return array_replace([
            'full_name' => 'Fictional Student',
            'email' => 'fictional.student@example.test',
            'password' => 'test-password',
            'role' => 'student',
        ], $overrides);
    }
}

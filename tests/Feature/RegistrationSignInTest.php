<?php

namespace Tests\Feature;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/*
 * Automatic sign-in after registration, for both roles. The account and its
 * profile are created in one transaction; only then is the user signed in,
 * with a new session ID and the usual 30-minute idle timer.
 */
class RegistrationSignInTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertSuccessful();
        config(['session.driver' => 'database', 'session.lifetime' => 30]);
        $this->withoutVite();
    }

    public function test_a_new_student_is_signed_in_and_sent_to_the_student_dashboard(): void
    {
        $response = $this->postJson('/register', $this->details())
            ->assertCreated()
            ->assertJsonPath('user.full_name', 'Fictional Student')
            ->assertJsonPath('redirect_to', '/student/dashboard');

        $user = User::where('email', 'new.person@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->student);

        $this->getJson('/auth/session')->assertOk()
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('expires_in', 30 * 60);
        $this->get('/student/dashboard')->assertOk();
        $this->getJson('/api/company/profile')->assertForbidden();
        $this->assertIsInt(session(ExpireIdleSession::LAST_ACTIVITY));
        $response->assertCookie(config('session.cookie'));
    }

    public function test_a_new_company_is_signed_in_and_sent_to_the_company_dashboard(): void
    {
        $this->postJson('/register', $this->details(['role' => 'company', 'company_name' => 'Fictional Studio']))
            ->assertCreated()
            ->assertJsonPath('redirect_to', '/company/dashboard');

        $this->getJson('/api/company/profile')->assertOk()->assertJsonPath('data.name', 'Fictional Studio');
        $this->getJson('/api/student/profile')->assertForbidden();
    }

    public function test_registration_starts_a_new_session_id(): void
    {
        $guest = $this->get('/register');
        $guestSession = $guest->getCookie(config('session.cookie'), false)->getValue();

        $registered = $this->withCookie(config('session.cookie'), $guestSession)
            ->postJson('/register', $this->details())
            ->assertCreated();

        $this->assertNotSame($guestSession, $registered->getCookie(config('session.cookie'), false)->getValue());
        $this->assertDatabaseMissing('sessions', ['id' => $guestSession, 'user_id' => User::firstOrFail()->id]);
    }

    public function test_invalid_registration_signs_nobody_in(): void
    {
        $this->postJson('/register', $this->details(['password' => 'short']))->assertUnprocessable();
        $this->postJson('/register', $this->details(['role' => 'company']))->assertUnprocessable();

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_duplicate_email_signs_nobody_in_and_leaves_the_existing_account_alone(): void
    {
        $existing = User::factory()->create(['email' => 'new.person@example.test']);

        $this->postJson('/register', $this->details())->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 1);
        $this->assertSame($existing->password, $existing->fresh()->password);
    }

    public function test_a_failed_profile_insert_rolls_back_and_signs_nobody_in(): void
    {
        Company::creating(fn () => throw new RuntimeException('profile insert failed'));

        $this->withoutExceptionHandling();
        try {
            $this->postJson('/register', $this->details(['role' => 'company', 'company_name' => 'Fictional Studio']));
            $this->fail('The registration should have failed.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertGuest('web');
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_a_signed_in_user_cannot_register_another_account(): void
    {
        $this->postJson('/register', $this->details())->assertCreated();

        $this->postJson('/register', $this->details(['email' => 'second@example.test']))->assertRedirect();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_still_needs_a_csrf_token(): void
    {
        $this->app->instance('env', 'local'); // CSRF is skipped only in the testing environment
        $this->postJson('/register', $this->details())->assertStatus(419);

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_browser_form_redirects_straight_to_the_dashboard(): void
    {
        $this->post('/register', $this->details(['role' => 'company', 'company_name' => 'Fictional Studio']))
            ->assertStatus(303)
            ->assertRedirect('/company/dashboard');
    }

    /** @return array<string, string> */
    private function details(array $overrides = []): array
    {
        return array_replace([
            'full_name' => 'Fictional Student',
            'email' => 'new.person@example.test',
            'password' => 'test-password',
            'role' => 'student',
        ], $overrides);
    }
}

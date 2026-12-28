<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/*
 * Findings of the pre-deployment security review (docs/deployment-evidence.md):
 * SEC-01 minimum password length, SEC-02 browser hardening headers.
 */
class SecurityHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
    }

    public function test_registration_rejects_a_password_shorter_than_eight_characters(): void
    {
        $this->postJson('/register', $this->student(['password' => 'short12']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_accepts_a_password_of_exactly_eight_characters(): void
    {
        $this->postJson('/register', $this->student(['password' => 'abcdefgh']))->assertCreated();

        $this->assertTrue(Hash::check('abcdefgh', User::firstOrFail()->password));
    }

    public function test_an_existing_account_with_a_short_password_can_still_sign_in(): void
    {
        $user = User::factory()->create(['password' => 'short']);

        $this->postJson('/login', ['email' => $user->email, 'password' => 'short'])->assertOk();
    }

    public function test_pages_and_api_responses_forbid_framing_and_sniffing(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $user->student()->create();

        foreach ([$this->get('/login'), $this->actingAs($user)->getJson('/api/student/profile'), $this->get('/health')] as $response) {
            $response->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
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

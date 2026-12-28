<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\AppServiceProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/*
 * Production hardening added for deployment: rate limiting, proxy trust,
 * no public route to private files, the production seeding guard and /health.
 */
class DeploymentHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();

        Route::get('/api/_test/request-info', fn (Request $request) => [
            'secure' => $request->isSecure(),
            'ip' => $request->ip(),
            'host' => $request->getHost(),
            'url' => url('/somewhere'),
        ])->middleware('web');
    }

    protected function tearDown(): void
    {
        AppServiceProvider::configureTrustedProxies('');

        parent::tearDown();
    }

    // ---- Rate limiting ----

    public function test_the_sixth_failed_login_in_a_minute_is_rejected_with_429(): void
    {
        $user = User::factory()->create(['password' => 'test-password']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/login', ['email' => $user->email, 'password' => 'incorrect'])->assertUnauthorized();
        }

        $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', fn (string $message) => str_starts_with($message, 'Too many attempts.'));

        $this->assertGuest('web');
    }

    public function test_one_blocked_email_does_not_block_another_user(): void
    {
        $blocked = User::factory()->create(['password' => 'test-password']);
        $other = User::factory()->create(['password' => 'other-password']);

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->postJson('/login', ['email' => $blocked->email, 'password' => 'incorrect']);
        }

        $this->postJson('/login', ['email' => $other->email, 'password' => 'other-password'])->assertOk();
    }

    public function test_the_login_limit_resets_after_the_waiting_time(): void
    {
        $user = User::factory()->create(['password' => 'test-password']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/login', ['email' => $user->email, 'password' => 'incorrect']);
        }
        $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password'])->assertStatus(429);

        $this->travel(61)->seconds();

        $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password'])->assertOk();
    }

    public function test_the_per_ip_login_cap_applies_across_different_emails(): void
    {
        config(['oppora.rate_limits.login_ip_per_minute' => 3]);

        foreach (['a', 'b', 'c'] as $name) {
            $this->postJson('/login', ['email' => "{$name}@example.test", 'password' => 'incorrect'])->assertUnauthorized();
        }

        $this->postJson('/login', ['email' => 'd@example.test', 'password' => 'incorrect'])->assertStatus(429);
    }

    public function test_registration_is_limited_per_ip(): void
    {
        config(['oppora.rate_limits.register_per_hour' => 2]);

        foreach (['first', 'second'] as $name) {
            $this->postJson('/register', $this->registration("{$name}@example.test"))->assertCreated();
            auth('web')->logout(); // registration signs in; the next attempt is a guest again
        }

        $this->postJson('/register', $this->registration('third@example.test'))
            ->assertStatus(429)
            ->assertJsonPath('message', fn (string $message) => str_starts_with($message, 'Too many attempts.'));
        $this->assertDatabaseMissing('users', ['email' => 'third@example.test']);
    }

    // ---- Trusted proxies ----

    public function test_no_proxy_is_trusted_by_default(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/api/_test/request-info', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.5'])
            ->assertJson(['secure' => false, 'ip' => '10.0.0.1']);
    }

    public function test_a_listed_proxy_sets_the_client_ip_and_https(): void
    {
        AppServiceProvider::configureTrustedProxies('10.0.0.1');

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/api/_test/request-info', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.5']);

        $response->assertJson(['secure' => true, 'ip' => '203.0.113.5']);
        $this->assertStringStartsWith('https://', $response->json('url'));
    }

    public function test_forwarded_headers_from_an_unlisted_address_are_ignored(): void
    {
        AppServiceProvider::configureTrustedProxies('10.0.0.1');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->getJson('/api/_test/request-info', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.5'])
            ->assertJson(['secure' => false, 'ip' => '198.51.100.7']);
    }

    public function test_the_forwarded_host_header_is_never_trusted(): void
    {
        AppServiceProvider::configureTrustedProxies('10.0.0.1');

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/api/_test/request-info', ['X-Forwarded-Host' => 'evil.example'])
            ->assertJsonPath('host', 'localhost');
    }

    public function test_a_wildcard_does_not_trust_every_proxy(): void
    {
        AppServiceProvider::configureTrustedProxies('*');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->getJson('/api/_test/request-info', ['X-Forwarded-Proto' => 'https'])
            ->assertJson(['secure' => false]);
    }

    public function test_a_trusted_proxy_client_ip_header_becomes_the_client_ip(): void
    {
        config(['oppora.trusted_proxy_client_ip_header' => 'X-Real-IP']);
        AppServiceProvider::configureTrustedProxies('100.0.0.0/8');

        $this->withServerVariables(['REMOTE_ADDR' => '100.64.0.3'])
            ->getJson('/api/_test/request-info', [
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-For' => '203.0.113.9, 100.64.0.7',
                'X-Real-IP' => '198.51.100.20',
            ])
            ->assertJson(['secure' => true, 'ip' => '198.51.100.20']);
    }

    public function test_the_client_ip_header_is_ignored_from_an_untrusted_peer(): void
    {
        config(['oppora.trusted_proxy_client_ip_header' => 'X-Real-IP']);
        AppServiceProvider::configureTrustedProxies('100.0.0.0/8');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->getJson('/api/_test/request-info', ['X-Forwarded-Proto' => 'https', 'X-Real-IP' => '203.0.113.50'])
            ->assertJson(['secure' => false, 'ip' => '198.51.100.7']);
    }

    public function test_the_client_ip_header_is_ignored_unless_configured(): void
    {
        AppServiceProvider::configureTrustedProxies('10.0.0.1');

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/api/_test/request-info', ['X-Forwarded-For' => '203.0.113.5', 'X-Real-IP' => '198.51.100.20'])
            ->assertJson(['ip' => '203.0.113.5']);
    }

    public function test_an_invalid_client_ip_header_value_is_ignored(): void
    {
        config(['oppora.trusted_proxy_client_ip_header' => 'X-Real-IP']);
        AppServiceProvider::configureTrustedProxies('10.0.0.1');

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/api/_test/request-info', ['X-Forwarded-For' => '203.0.113.5', 'X-Real-IP' => 'not-an-ip'])
            ->assertJson(['ip' => '203.0.113.5']);
    }

    public function test_login_limits_count_each_visitor_behind_the_proxy_separately(): void
    {
        config(['oppora.trusted_proxy_client_ip_header' => 'X-Real-IP', 'oppora.rate_limits.login_ip_per_minute' => 3]);
        AppServiceProvider::configureTrustedProxies('100.0.0.0/8');
        $attempt = fn (string $visitor, string $email) => $this->withServerVariables(['REMOTE_ADDR' => '100.64.0.3'])
            ->postJson('/login', ['email' => $email, 'password' => 'wrong-password'], ['X-Real-IP' => $visitor]);

        foreach (['a', 'b', 'c'] as $name) {
            $attempt('198.51.100.1', "{$name}@example.test")->assertUnauthorized();
        }
        $attempt('198.51.100.1', 'd@example.test')->assertStatus(429);
        $attempt('198.51.100.2', 'd@example.test')->assertUnauthorized();
    }

    // ---- Private files, seeding, health ----

    public function test_private_files_cannot_be_downloaded_by_path(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('cvs/secret.pdf', '%PDF-1.4 private CV content');

        $this->assertFalse(Route::has('storage.local'));

        // The React catch-all answers with the app page, never with the file.
        $response = $this->get('/storage/cvs/secret.pdf')
            ->assertOk()
            ->assertDontSee('private CV content');
        $this->assertStringStartsWith('text/html', (string) $response->headers->get('Content-Type'));
    }

    public function test_the_demo_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->app->make(DatabaseSeeder::class)->run();
            $this->fail('The seeder ran in production.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('must not run in production', $e->getMessage());
        }

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('opportunities');
    }

    public function test_health_reports_ok_without_starting_a_session(): void
    {
        config(['session.driver' => 'database']);

        $response = $this->get('/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'checks' => ['database' => true, 'storage' => true]]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertDatabaseEmpty('sessions');
    }

    public function test_health_checks_the_configured_private_storage_folder(): void
    {
        // A misconfigured volume path: a plain file sits where the CV folder should be.
        $blocked = storage_path('framework/testing/blocked-private-'.uniqid());
        file_put_contents($blocked, 'not a folder');
        config(['filesystems.disks.local.root' => $blocked]);
        Storage::forgetDisk('local');

        try {
            $this->get('/health')
                ->assertStatus(503)
                ->assertJsonPath('checks.storage', false)
                ->assertJsonPath('checks.database', true);
        } finally {
            unlink($blocked);
            Storage::forgetDisk('local');
        }
    }

    public function test_health_reports_503_when_the_database_is_unreachable(): void
    {
        config([
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => storage_path('framework/testing/missing/none.sqlite'), 'prefix' => ''],
            'database.default' => 'broken',
        ]);
        DB::purge('broken');

        $this->get('/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'unavailable')
            ->assertJsonPath('checks.database', false);
    }

    /** @return array<string, string> */
    private function registration(string $email): array
    {
        return ['full_name' => 'Test Student', 'email' => $email, 'password' => 'password-123', 'role' => 'student'];
    }
}

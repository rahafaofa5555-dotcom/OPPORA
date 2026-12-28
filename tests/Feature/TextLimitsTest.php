<?php

namespace Tests\Feature;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Skill;
use App\Models\Student;
use App\Models\User;
use App\Support\TextLimits;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Field-specific character limits (docs/long-text.md): the same numbers in the browser
 * and on the server, counted in characters, and records saved before a limit was
 * lowered stay readable and editable without changing their text.
 */
class TextLimitsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
    }

    public function test_browser_limits_match_the_server_limits(): void
    {
        $js = file_get_contents(resource_path('js/limits.js'));

        preg_match('/export const LIMITS = \{(.*?)\};/s', $js, $block);
        preg_match_all('/^\s*(\w+): (\d+),$/m', $block[1] ?? '', $pairs, PREG_SET_ORDER);
        $browser = [];
        foreach ($pairs as [, $key, $value]) {
            $browser[$key] = (int) $value;
        }

        $this->assertSame(TextLimits::LIMITS, $browser);
        $this->assertMatchesRegularExpression('/export const MAX_TAGS = '.TextLimits::MAX_TAGS.';/', $js);
    }

    public function test_registration_accepts_exactly_the_limit_and_rejects_one_more(): void
    {
        $limit = TextLimits::of('full_name');

        $this->postJson('/register', $this->registration(['full_name' => str_repeat('a', $limit + 1)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('full_name');
        $this->assertGuest('web');

        $this->postJson('/register', $this->registration([
            'role' => 'company',
            'full_name' => str_repeat('a', $limit),
            'company_name' => str_repeat('c', TextLimits::of('company_name') + 1),
        ]))->assertUnprocessable()->assertJsonValidationErrors('company_name');

        $this->postJson('/register', $this->registration(['full_name' => str_repeat('a', $limit)]))->assertCreated();
    }

    public function test_limits_count_arabic_characters_not_bytes(): void
    {
        // 100 Arabic letters are 200 bytes in UTF-8 but exactly the 100-character limit.
        $name = str_repeat('س', TextLimits::of('full_name'));
        $this->assertGreaterThan(TextLimits::of('full_name'), strlen($name));

        $this->postJson('/register', $this->registration(['full_name' => $name]))->assertCreated();
        $this->assertDatabaseHas('users', ['full_name' => $name]);
    }

    public function test_new_company_text_over_the_limit_is_rejected(): void
    {
        $company = Company::factory()->create(['name' => 'Short Name']);

        $this->signIn($company->user)
            ->putJson('/api/company/profile', [
                'name' => str_repeat('n', TextLimits::of('company_name') + 1),
                'location' => str_repeat('l', TextLimits::of('location') + 1),
                'description' => str_repeat('d', TextLimits::of('company_description') + 1),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'location', 'description']);

        $this->assertSame('Short Name', $company->fresh()->name);
    }

    public function test_company_saved_before_the_limits_keeps_its_text_and_can_still_save(): void
    {
        // Like a real company profile created when the limit was 255 characters.
        $longName = str_repeat('Artizen ', 25).'Company'; // 207 characters
        $longLocation = trim(str_repeat('شارع قرقارش، طرابلس، ليبيا — ', 7)); // well over 150
        $company = Company::factory()->create(['name' => $longName, 'location' => $longLocation]);

        $this->signIn($company->user)->getJson('/api/company/profile')
            ->assertOk()
            ->assertJsonPath('data.name', $longName)
            ->assertJsonPath('data.location', $longLocation);

        // Saving the form unchanged, or changing only the website, works.
        $this->signIn($company->user)
            ->putJson('/api/company/profile', ['name' => $longName, 'location' => $longLocation, 'website' => 'artizen.example'])
            ->assertOk()
            ->assertJsonPath('data.name', $longName);

        $this->assertSame($longName, $company->fresh()->name);

        // It cannot grow past what was already stored.
        $this->signIn($company->user)
            ->putJson('/api/company/profile', ['name' => $longName.'X'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_opportunity_limits_apply_to_new_posts_and_keep_old_long_posts_editable(): void
    {
        $company = Company::factory()->create();

        $this->signIn($company->user)
            ->postJson('/api/company/opportunities', $this->opportunity(['title' => str_repeat('t', TextLimits::of('opportunity_title') + 1)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');

        $this->signIn($company->user)
            ->postJson('/api/company/opportunities', $this->opportunity(['title' => str_repeat('t', TextLimits::of('opportunity_title'))]))
            ->assertCreated();

        $oldTitle = str_repeat('Artizen', 30); // 210 characters, no spaces
        $old = Opportunity::factory()->create(['company_id' => $company->id, 'title' => $oldTitle]);

        $this->signIn($company->user)
            ->putJson("/api/company/opportunities/{$old->id}", $this->opportunity(['title' => $oldTitle, 'description' => 'Updated description.']))
            ->assertOk()
            ->assertJsonPath('data.title', $oldTitle);

        $this->assertSame('Updated description.', $old->fresh()->description);
    }

    public function test_another_companys_long_post_does_not_widen_the_limit_for_new_posts(): void
    {
        $other = Opportunity::factory()->create(['title' => str_repeat('x', 240)]);
        $company = Company::factory()->create();

        $this->signIn($company->user)
            ->postJson('/api/company/opportunities', $this->opportunity(['title' => str_repeat('x', 240)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');

        $this->signIn($company->user)
            ->putJson("/api/company/opportunities/{$other->id}", $this->opportunity())
            ->assertForbidden();

        // Another company's stored text never widens the limit, so a too-long title is
        // rejected the same way whatever that company saved.
        $this->signIn($company->user)
            ->putJson("/api/company/opportunities/{$other->id}", $this->opportunity(['title' => str_repeat('x', 240)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
    }

    public function test_student_tags_have_a_limit_but_existing_long_tags_stay(): void
    {
        $student = Student::factory()->create();
        $oldSkill = str_repeat('Interaction Design ', 4).'Research'; // 84 characters
        $student->skills()->attach(Skill::create(['name' => $oldSkill]));

        $this->signIn($student->user)
            ->putJson('/api/student/profile', [
                'full_name' => $student->user->full_name,
                'skills' => [$oldSkill, str_repeat('s', TextLimits::of('tag') + 1)],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['skills.1'])
            ->assertJsonMissingValidationErrors(['skills.0']);

        $this->signIn($student->user)
            ->putJson('/api/student/profile', [
                'full_name' => $student->user->full_name,
                'skills' => [$oldSkill, str_repeat('s', TextLimits::of('tag'))],
                'interests' => array_map(fn ($i) => "Interest {$i}", range(1, TextLimits::MAX_TAGS)),
            ])
            ->assertOk()
            ->assertJsonPath('data.skills.0', $oldSkill);
    }

    public function test_student_saved_before_the_limits_can_still_save_their_profile(): void
    {
        $longName = str_repeat('ArtizenArtizen', 10); // 140 characters
        $student = Student::factory()->create(['university' => str_repeat('University ', 16)]);
        $student->user->update(['full_name' => $longName]);

        $this->signIn($student->user)
            ->putJson('/api/student/profile', [
                'full_name' => $longName,
                'university' => $student->university,
                'major' => 'Software Engineering',
            ])
            ->assertOk()
            ->assertJsonPath('data.full_name', $longName);
    }

    public function test_search_query_is_limited(): void
    {
        $student = Student::factory()->create();

        $this->signIn($student->user)
            ->getJson('/api/opportunities?q='.str_repeat('q', TextLimits::of('search') + 1))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    private function registration(array $overrides = []): array
    {
        return [
            'full_name' => 'Layla Mansour',
            'email' => 'layla'.uniqid().'@example.test',
            'password' => 'correct-horse-battery',
            'role' => 'student',
            ...$overrides,
        ];
    }

    private function opportunity(array $overrides = []): array
    {
        return [
            'title' => 'Software Engineering Intern',
            'type' => 'internship',
            'field' => 'Software Engineering',
            'description' => 'Join our platform team for a 3-month internship.',
            'requirements' => "Third- or fourth-year student\nJava or Python",
            'responsibilities' => "Implement REST endpoints\nWrite unit tests",
            'deadline' => today()->addMonth()->toDateString(),
            ...$overrides,
        ];
    }

    private function signIn(User $user): static
    {
        return $this->actingAs($user, 'web')
            ->withSession([ExpireIdleSession::LAST_ACTIVITY => now()->getTimestamp()]);
    }
}

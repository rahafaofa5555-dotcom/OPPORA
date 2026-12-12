<?php

namespace Tests\Feature;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SearchOpportunitiesTest extends TestCase
{
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
        $this->student = Student::factory()->create()->user;

        $nova = Company::factory()->create(['name' => 'NovaTech Solutions']);
        $medina = Company::factory()->create(['name' => 'Medina Systems']);
        $this->opportunity($nova, 'Software Engineering Intern', 'internship', 'Software Engineering', ['requirements' => 'Java and SQL']);
        $this->opportunity($medina, 'Backend Developer Intern', 'internship', 'Software Engineering');
        $this->opportunity($nova, 'Junior Software Engineer', 'entry_level_job', 'Software Engineering');
        $this->opportunity($medina, 'Network Support Intern', 'internship', 'Networking', ['description' => 'Help run the 100% uptime network.']);
        $this->opportunity($medina, 'Closed Software Role', 'internship', 'Software Engineering', ['status' => 'closed']);
        $this->opportunity($medina, 'Expired Software Role', 'internship', 'Software Engineering', ['deadline' => today()->subDay()->toDateString()]);
    }

    public function test_keyword_searches_title_field_description_requirements_and_company(): void
    {
        $this->assertTitles('?q=software', ['Software Engineering Intern', 'Backend Developer Intern', 'Junior Software Engineer']); // field also matches
        $this->assertTitles('?q=NETWORK', ['Network Support Intern']); // ignores upper/lower case
        $this->assertTitles('?q=java', ['Software Engineering Intern']); // requirements
        $this->assertTitles('?q=medina', ['Backend Developer Intern', 'Network Support Intern']); // company name
        $this->assertTitles('?q='.urlencode('  backend  '), ['Backend Developer Intern']); // spaces trimmed
        $this->assertTitles('?q=nothing-like-this', []);
    }

    public function test_percent_and_underscore_are_searched_as_typed(): void
    {
        $this->assertTitles('?q='.urlencode('100%'), ['Network Support Intern']);
        $this->assertTitles('?q=_', []);
    }

    public function test_filter_by_type(): void
    {
        $this->assertTitles('?type[]=entry_level_job', ['Junior Software Engineer']);
        $this->assertTitles('?type=internship', ['Software Engineering Intern', 'Backend Developer Intern', 'Network Support Intern']);
        $this->assertTitles('?type[]=internship&type[]=entry_level_job', ['Software Engineering Intern', 'Backend Developer Intern', 'Junior Software Engineer', 'Network Support Intern']);
    }

    public function test_filter_by_field(): void
    {
        $this->assertTitles('?field=Networking', ['Network Support Intern']);
        $this->assertTitles('?field='.urlencode('Data Science'), []);
    }

    public function test_keyword_and_filters_combine(): void
    {
        $this->assertTitles('?q=software&type[]=internship&field='.urlencode('Software Engineering'), ['Software Engineering Intern', 'Backend Developer Intern']);
    }

    public function test_closed_and_expired_never_appear(): void
    {
        $this->assertTitles('?q=role', []);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->signIn()->getJson('/api/opportunities?type[]=full_time')->assertUnprocessable()->assertJsonValidationErrors('type.0');
        $this->signIn()->getJson('/api/opportunities?q='.str_repeat('a', 101))->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_results_are_paged_with_total(): void
    {
        $company = Company::factory()->create();
        for ($i = 0; $i < 25; $i++) {
            $this->opportunity($company, "Data Intern $i", 'internship', 'Data Science');
        }

        $this->signIn()->getJson('/api/opportunities?field='.urlencode('Data Science'))
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.last_page', 2);

        $this->signIn()->getJson('/api/opportunities?field='.urlencode('Data Science').'&page=2')
            ->assertJsonCount(5, 'data');
    }

    /** NFR-03: with 1,000 opportunities stored, a search answers well within 2 seconds. */
    public function test_search_stays_fast_with_1000_opportunities(): void
    {
        $companies = Company::factory()->count(20)->create();
        $rows = [];
        $fields = ['Software Engineering', 'Networking', 'Data Science', 'Cybersecurity'];
        for ($i = 0; $i < 1000; $i++) {
            $rows[] = [
                'company_id' => $companies[$i % 20]->id,
                'title' => "Opportunity $i",
                'type' => $i % 3 ? 'internship' : 'entry_level_job',
                'field' => $fields[$i % 4],
                'description' => 'A description long enough to be realistic for a search test. '.str_repeat('Lorem ipsum ', 20),
                'requirements' => 'Requirements text',
                'responsibilities' => 'Responsibilities text',
                'deadline' => today()->addDays(1 + $i % 60)->toDateString(),
                'status' => $i % 10 ? 'open' : 'closed',
                'posted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            Opportunity::insert($chunk);
        }

        $slowest = 0;
        foreach (['?q=lorem', '?q=opportunity%2099&type[]=internship', '?field=Networking', '?q=medina&field=Networking&type[]=internship'] as $query) {
            $start = microtime(true);
            $this->signIn()->getJson('/api/opportunities'.$query)->assertOk();
            $slowest = max($slowest, microtime(true) - $start);
        }

        $this->assertLessThan(2.0, $slowest, "Slowest search took {$slowest}s");
    }

    // ---- Helpers ----

    private function assertTitles(string $query, array $titles): void
    {
        $response = $this->signIn()->getJson('/api/opportunities'.$query)->assertOk();
        $this->assertEqualsCanonicalizing($titles, $response->json('data.*.title'), "Query: $query");
        $this->assertSame(count($titles), $response->json('meta.total'));
    }

    private function opportunity(Company $company, string $title, string $type, string $field, array $extra = []): Opportunity
    {
        return Opportunity::factory()->create([
            'company_id' => $company->id,
            'title' => $title,
            'type' => $type,
            'field' => $field,
            ...$extra,
        ]);
    }

    private function signIn(): static
    {
        return $this->actingAs($this->student, 'web')
            ->withSession([ExpireIdleSession::LAST_ACTIVITY => now()->getTimestamp()]);
    }
}

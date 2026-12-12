<?php

namespace Tests\Feature;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\Application;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OpportunityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
    }

    // ---- Company: publish (FR-05) ----

    public function test_company_publishes_an_opportunity(): void
    {
        $company = Company::factory()->create();

        $this->signIn($company->user)
            ->postJson('/api/company/opportunities', $this->valid(['title' => '  Backend Intern ']))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Backend Intern')
            ->assertJsonPath('data.type', 'internship')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.deadline', today()->addMonth()->toDateString());

        $opportunity = Opportunity::sole();
        $this->assertSame($company->id, $opportunity->company_id);
        $this->assertNotNull($opportunity->posted_at);
    }

    public function test_all_fields_are_required(): void
    {
        $company = Company::factory()->create();

        $this->signIn($company->user)
            ->postJson('/api/company/opportunities', ['title' => ' '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'type', 'field', 'description', 'requirements', 'responsibilities', 'deadline']);
    }

    public function test_type_must_be_internship_or_entry_level_job(): void
    {
        $company = Company::factory()->create();

        $this->signIn($company->user)
            ->postJson('/api/company/opportunities', $this->valid(['type' => 'full_time']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type' => 'Choose Internship or Entry-Level Job.']);

        $this->signIn($company->user)
            ->postJson('/api/company/opportunities', $this->valid(['type' => 'entry_level_job']))
            ->assertCreated();
    }

    public function test_deadline_must_be_in_the_future(): void
    {
        $company = Company::factory()->create();

        foreach ([today()->toDateString(), today()->subDay()->toDateString()] as $deadline) {
            $this->signIn($company->user)
                ->postJson('/api/company/opportunities', $this->valid(['deadline' => $deadline]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['deadline' => 'The deadline must be a future date.']);
        }

        $this->assertSame(0, Opportunity::count());
    }

    // ---- Company: list, edit, close ----

    public function test_company_sees_only_its_own_opportunities_with_counts(): void
    {
        $company = Company::factory()->create(['name' => 'NovaTech']);
        $mine = Opportunity::factory()->create(['company_id' => $company->id, 'title' => 'Mine']);
        Opportunity::factory()->create(['company_id' => $company->id, 'title' => 'Old', 'status' => 'closed']);
        Opportunity::factory()->create(['title' => 'Someone else']);
        $this->apply($mine, 'pending');
        $this->apply($mine, 'under_review');
        $this->apply($mine, 'pending');

        $this->signIn($company->user)
            ->getJson('/api/company/opportunities')
            ->assertOk()
            ->assertJsonPath('company.name', 'NovaTech')
            ->assertJsonPath('stats', ['open' => 1, 'applications' => 3, 'pending' => 2, 'under_review' => 1])
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Mine') // open ones first
            ->assertJsonPath('data.0.applications_count', 3)
            ->assertJsonPath('data.1.title', 'Old');
    }

    public function test_company_edits_its_opportunity(): void
    {
        $company = Company::factory()->create();
        $opportunity = Opportunity::factory()->create(['company_id' => $company->id]);
        $postedAt = $opportunity->posted_at;

        $this->signIn($company->user)
            ->putJson("/api/company/opportunities/{$opportunity->id}", $this->valid(['title' => 'Junior Software Engineer', 'type' => 'entry_level_job']))
            ->assertOk()
            ->assertJsonPath('data.title', 'Junior Software Engineer')
            ->assertJsonPath('data.type', 'entry_level_job');

        $this->assertEquals($postedAt, $opportunity->fresh()->posted_at);
    }

    public function test_company_closes_its_opportunity_and_cannot_edit_it_after(): void
    {
        $company = Company::factory()->create();
        $opportunity = Opportunity::factory()->create(['company_id' => $company->id]);
        $this->apply($opportunity, 'pending');

        $this->signIn($company->user)
            ->patchJson("/api/company/opportunities/{$opportunity->id}/close")
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->assertSame(1, $opportunity->applications()->count()); // applications are kept

        $this->signIn($company->user)
            ->putJson("/api/company/opportunities/{$opportunity->id}", $this->valid())
            ->assertUnprocessable();
    }

    public function test_company_cannot_touch_another_companys_opportunity(): void
    {
        $company = Company::factory()->create();
        $other = Opportunity::factory()->create(['title' => 'Theirs']);

        $this->signIn($company->user)->getJson("/api/company/opportunities/{$other->id}")->assertForbidden();
        $this->signIn($company->user)->putJson("/api/company/opportunities/{$other->id}", $this->valid())->assertForbidden();
        $this->signIn($company->user)->patchJson("/api/company/opportunities/{$other->id}/close")->assertForbidden();

        $this->assertSame('Theirs', $other->fresh()->title);
        $this->assertSame('open', $other->fresh()->status);
    }

    public function test_students_and_guests_cannot_manage_opportunities(): void
    {
        $student = Student::factory()->create();
        $opportunity = Opportunity::factory()->create();

        $this->signIn($student->user)->postJson('/api/company/opportunities', $this->valid())->assertForbidden();
        $this->signIn($student->user)->patchJson("/api/company/opportunities/{$opportunity->id}/close")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/company/opportunities')->assertUnauthorized();
        $this->postJson('/api/company/opportunities', $this->valid())->assertUnauthorized();
    }

    // ---- Students: browse and details ----

    public function test_students_see_only_open_opportunities_with_a_future_deadline(): void
    {
        $company = Company::factory()->create(['name' => 'NovaTech', 'location' => 'Tripoli']);
        Opportunity::factory()->create(['company_id' => $company->id, 'title' => 'Later', 'deadline' => today()->addMonths(2)->toDateString()]);
        Opportunity::factory()->create(['company_id' => $company->id, 'title' => 'Soon', 'deadline' => today()->addDay()->toDateString()]);
        Opportunity::factory()->create(['company_id' => $company->id, 'title' => 'Last day', 'deadline' => today()->toDateString()]);
        Opportunity::factory()->create(['title' => 'Closed', 'status' => 'closed']);
        Opportunity::factory()->create(['title' => 'Expired', 'deadline' => today()->subDay()->toDateString()]);

        $this->signIn(Student::factory()->create()->user)
            ->getJson('/api/opportunities')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.*.title', ['Last day', 'Soon', 'Later']) // nearest deadline first
            ->assertJsonPath('data.0.company.name', 'NovaTech')
            ->assertJsonPath('data.0.company.location', 'Tripoli')
            ->assertJsonMissingPath('data.0.applications_count');
    }

    public function test_student_views_opportunity_details(): void
    {
        $opportunity = Opportunity::factory()->create(['requirements' => "Java\nSQL"]);

        $this->signIn(Student::factory()->create()->user)
            ->getJson("/api/opportunities/{$opportunity->id}")
            ->assertOk()
            ->assertJsonPath('data.title', $opportunity->title)
            ->assertJsonPath('data.requirements', "Java\nSQL")
            ->assertJsonPath('data.company.name', $opportunity->company->name);
    }

    public function test_closed_or_expired_details_are_not_found(): void
    {
        $student = Student::factory()->create();
        $closed = Opportunity::factory()->create(['status' => 'closed']);
        $expired = Opportunity::factory()->create(['deadline' => today()->subDay()->toDateString()]);

        $this->signIn($student->user)->getJson("/api/opportunities/{$closed->id}")->assertNotFound();
        $this->signIn($student->user)->getJson("/api/opportunities/{$expired->id}")->assertNotFound();
        $this->signIn($student->user)->getJson('/api/opportunities/999')->assertNotFound();
    }

    // ---- Helpers ----

    private function valid(array $overrides = []): array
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

    private function apply(Opportunity $opportunity, string $status): Application
    {
        return Application::create([
            'student_id' => Student::factory()->create()->id,
            'opportunity_id' => $opportunity->id,
            'submitted_at' => now(),
            'status' => $status,
            'status_updated_at' => now(),
        ]);
    }

    private function signIn(User $user): static
    {
        return $this->actingAs($user, 'web')
            ->withSession([ExpireIdleSession::LAST_ACTIVITY => now()->getTimestamp()]);
    }
}

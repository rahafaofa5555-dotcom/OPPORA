<?php

namespace Tests\Feature;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\Application;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationManagementTest extends TestCase
{
    private Student $student;

    private Opportunity $opportunity;

    private Application $application;

    private User $owner;

    private string $list;

    private string $detail;

    private const TRACK = '/api/student/applications';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        Storage::fake('local');
        $this->freezeSecond();
        $this->student = Student::factory()->create();
        $this->opportunity = Opportunity::factory()->create();
        $this->owner = $this->opportunity->company->user;
        $this->application = $this->submit($this->student, $this->opportunity);
        $this->list = "/api/company/opportunities/{$this->opportunity->id}/applications";
        $this->detail = "/api/company/applications/{$this->application->id}";
    }

    private function submit(Student $student, Opportunity $opportunity): Application
    {
        $application = $student->applications()->create([
            'opportunity_id' => $opportunity->id, 'status' => 'pending',
            'submitted_at' => now(), 'status_updated_at' => now(),
        ]);
        $application->statusHistories()->create([
            'old_status' => null, 'new_status' => 'pending', 'changed_by' => null, 'changed_at' => now(),
        ]);

        return $application;
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user, 'web')->withSession([ExpireIdleSession::LAST_ACTIVITY => now()->timestamp]);
    }

    public function test_review_is_scoped_to_the_requested_opportunity_and_protects_private_profile_data(): void
    {
        $this->submit(Student::factory()->create(), Opportunity::factory()->create());
        $this->student->skills()->create(['name' => 'PHP']);
        $this->student->interests()->create(['name' => 'Web']);
        Storage::disk('local')->put('cvs/private.pdf', '%PDF-1.4 example');
        $this->student->cv()->create([
            'file_name' => 'resume.pdf', 'file_path' => 'cvs/private.pdf',
            'file_size_kb' => 1, 'uploaded_at' => now(),
        ]);
        $this->opportunity->update(['status' => 'closed']);
        $this->signIn($this->owner);
        $this->getJson($this->list)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->application->id)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.submitted_at', now()->toJSON())
            ->assertJsonPath('data.0.applicant', ['full_name' => $this->student->user->full_name]);

        $this->getJson($this->detail)->assertOk()->assertJsonPath('data.applicant', [
            'full_name' => $this->student->user->full_name,
            'university' => $this->student->university, 'major' => $this->student->major,
            'skills' => ['PHP'], 'interests' => ['Web'], 'cv_url' => $this->detail.'/cv',
        ])->assertDontSee('cvs/private.pdf')->assertDontSee($this->student->user->email);
        $this->getJson($this->detail.'/cv')->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertStreamedContent('%PDF-1.4 example');
    }

    public function test_company_routes_reject_guests_students_and_other_companies(): void
    {
        foreach ([null, $this->student->user, Company::factory()->create()->user] as $actor) {
            if ($actor) {
                $this->signIn($actor);
            }
            $expected = $actor ? 403 : 401;
            foreach ([$this->list, $this->detail, $this->detail.'/cv'] as $url) {
                $this->getJson($url)->assertStatus($expected)->assertJsonMissingPath('data');
            }
            $this->patchJson($this->detail.'/status', ['status' => 'under_review'])->assertStatus($expected);
        }
        $this->assertSame('pending', $this->application->fresh()->status);
        $this->assertDatabaseCount('application_status_histories', 1);
    }

    public function test_both_decisions_preserve_initial_history_and_record_each_actor_and_time(): void
    {
        $this->signIn($this->owner);
        foreach (['accepted', 'rejected'] as $decision) {
            $application = $decision === 'accepted' ? $this->application : $this->submit(Student::factory()->create(), $this->opportunity);
            $initial = $application->statusHistories()->sole();
            foreach (['pending' => 'under_review', 'under_review' => $decision] as $old => $new) {
                $this->travel(1)->minute();
                $this->patchJson("/api/company/applications/{$application->id}/status", ['status' => $new])
                    ->assertOk()->assertJsonPath('data.status', $new)
                    ->assertJsonPath('data.status_updated_at', now()->toJSON())
                    ->assertJsonMissingPath('data.applicant');
                $this->assertSame($new, $application->fresh()->status);
                $entry = $application->statusHistories()->latest('id')->firstOrFail();
                $this->assertSame($old, $entry->old_status);
                $this->assertSame($new, $entry->new_status);
                $this->assertSame($this->owner->id, $entry->changed_by);
                $this->assertEquals(now(), $entry->changed_at);
            }
            $this->assertSame(3, $application->statusHistories()->count());
            $this->assertSame($initial->getAttributes(), $initial->fresh()->getAttributes());
        }
    }

    public function test_every_disallowed_transition_leaves_status_timestamp_and_history_unchanged(): void
    {
        $this->signIn($this->owner);
        $this->travel(1)->minute();
        foreach ([
            'pending' => ['pending', 'accepted', 'rejected', 'unknown', null, ['accepted']],
            'under_review' => ['pending', 'under_review'],
            'accepted' => ['pending', 'under_review', 'accepted', 'rejected'],
            'rejected' => ['pending', 'under_review', 'accepted', 'rejected'],
        ] as $old => $targets) {
            $this->application->update(['status' => $old]);
            $before = $this->application->fresh()->getAttributes();
            foreach ($targets as $target) {
                $this->patchJson($this->detail.'/status', ['status' => $target])
                    ->assertUnprocessable()->assertJsonValidationErrors('status');
                $this->assertSame($before, $this->application->fresh()->getAttributes());
            }
        }
        $this->assertDatabaseCount('application_status_histories', 1);
    }

    public function test_history_fields_cannot_be_supplied_by_the_client(): void
    {
        $this->signIn($this->owner);
        foreach (['changed_by', 'changed_at', 'status_updated_at', 'old_status', 'new_status'] as $field) {
            $this->patchJson($this->detail.'/status', ['status' => 'under_review', $field => '1'])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertSame('pending', $this->application->fresh()->status);
        $this->assertDatabaseCount('application_status_histories', 1);
    }

    public function test_history_failure_rolls_back_the_status_and_timestamp(): void
    {
        $this->signIn($this->owner);
        $before = $this->application->fresh()->getAttributes();
        $this->travel(1)->minute();
        DB::statement("CREATE TRIGGER fail_history BEFORE INSERT ON application_status_histories
            BEGIN SELECT RAISE(ABORT, 'history failure'); END");
        $this->patchJson($this->detail.'/status', ['status' => 'under_review'])->assertStatus(500);
        $this->assertSame($before, $this->application->fresh()->getAttributes());
        $this->assertDatabaseCount('application_status_histories', 1);
    }

    public function test_stale_decision_cannot_overwrite_a_competing_decision_or_append_history(): void
    {
        $this->signIn($this->owner);
        $this->patchJson($this->detail.'/status', ['status' => 'under_review'])->assertOk();

        // Simulate another writer committing after route binding has read under_review.
        Application::retrieved(function (Application $snapshot) {
            if ($snapshot->status === 'under_review') {
                DB::transaction(function () use ($snapshot) {
                    Application::whereKey($snapshot->id)->update(['status' => 'accepted', 'status_updated_at' => now()]);
                    $snapshot->statusHistories()->create([
                        'old_status' => 'under_review', 'new_status' => 'accepted',
                        'changed_by' => $this->owner->id, 'changed_at' => now(),
                    ]);
                });
            }
        });

        $this->patchJson($this->detail.'/status', ['status' => 'rejected'])->assertConflict();
        $this->assertSame('accepted', $this->application->fresh()->status);
        $this->assertSame(['pending', 'under_review', 'accepted'],
            $this->application->statusHistories()->orderBy('id')->pluck('new_status')->all());
    }

    public function test_tracking_uses_the_session_and_shows_current_status_even_after_closure(): void
    {
        $other = Student::factory()->create();
        $this->submit($other, $this->opportunity);
        $this->signIn($this->owner);
        $this->patchJson($this->detail.'/status', ['status' => 'under_review'])->assertOk();
        $this->opportunity->update(['status' => 'closed']);
        $this->signIn($this->student->user);
        $this->getJson(self::TRACK.'?student_id='.$other->id)->assertOk()->assertExactJson(['data' => [[
            'id' => $this->application->id, 'opportunity_id' => $this->opportunity->id,
            'opportunity_title' => $this->opportunity->title,
            'company_name' => $this->opportunity->company->name,
            'submitted_at' => now()->toJSON(), 'status_updated_at' => now()->toJSON(),
            'status' => 'under_review',
        ]]]);
    }

    public function test_tracking_rejects_guests_and_companies_and_returns_empty_for_new_students(): void
    {
        $this->getJson(self::TRACK)->assertUnauthorized();
        $this->signIn($this->owner);
        $this->getJson(self::TRACK)->assertForbidden();
        $this->signIn(Student::factory()->create()->user);
        $this->getJson(self::TRACK)->assertOk()->assertExactJson(['data' => []]);
    }
}

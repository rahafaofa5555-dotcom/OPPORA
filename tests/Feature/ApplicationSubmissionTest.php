<?php

namespace Tests\Feature;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\Application;
use App\Models\Opportunity;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationSubmissionTest extends TestCase
{
    private const URL = '/api/student/applications';

    private Opportunity $opportunity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        Storage::fake('local');
        $this->freezeSecond();
        $this->opportunity = Opportunity::factory()->create();
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user, 'web')->withSession([ExpireIdleSession::LAST_ACTIVITY => now()->timestamp]);
    }

    private function applicant(): Student
    {
        $student = Student::factory()->create();
        $this->signIn($student->user);
        $this->post('/api/student/cv', [
            'cv' => UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4\n%%EOF"),
        ], ['Accept' => 'application/json'])->assertCreated();

        return $student;
    }

    private function assertNoSubmission(): void
    {
        $this->assertDatabaseCount('applications', 0);
        $this->assertDatabaseCount('application_status_histories', 0);
    }

    public function test_submission_on_deadline_creates_one_pending_application_and_initial_history(): void
    {
        $student = $this->applicant();
        $this->opportunity->update(['deadline' => today()]);
        $response = $this->postJson(self::URL, ['opportunity_id' => $this->opportunity->id])->assertCreated();
        $application = Application::sole();
        $response->assertExactJson(['data' => [
            'id' => $application->id,
            'opportunity_id' => $this->opportunity->id,
            'status' => 'pending',
            'submitted_at' => now()->toJSON(),
            'status_updated_at' => now()->toJSON(),
        ]]);
        $this->assertSame($student->id, $application->student_id);
        $this->assertEquals(now(), $application->submitted_at);
        $this->assertEquals(now(), $application->status_updated_at);
        $history = $application->statusHistories()->sole();
        $this->assertNull($history->old_status);
        $this->assertNull($history->changed_by);
        $this->assertSame('pending', $history->new_status);
        $this->assertEquals(now(), $history->changed_at);
        $this->signIn($this->opportunity->company->user);
        $this->get("/api/company/applications/{$application->id}/cv")->assertOk();
    }

    public function test_guest_company_and_account_without_student_profile_cannot_apply(): void
    {
        $body = ['opportunity_id' => $this->opportunity->id];
        $this->postJson(self::URL, $body)->assertUnauthorized();
        $this->signIn($this->opportunity->company->user);
        $this->postJson(self::URL, $body)->assertForbidden();
        $this->signIn(User::factory()->create());
        $this->postJson(self::URL, $body)->assertNotFound();
        $this->assertNoSubmission();
    }

    public function test_invalid_ids_and_server_controlled_fields_are_rejected(): void
    {
        $this->applicant();
        foreach ([null, true, 0, -1, 'bad', [], 99999] as $id) {
            $this->postJson(self::URL, ['opportunity_id' => $id])->assertUnprocessable()->assertJsonValidationErrors('opportunity_id');
        }
        foreach (['student_id', 'user_id', 'cv_id', 'status', 'submitted_at', 'status_updated_at'] as $field) {
            $this->postJson(self::URL, ['opportunity_id' => $this->opportunity->id, $field => '1'])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertNoSubmission();
    }

    public function test_another_students_cv_or_missing_private_file_cannot_be_used(): void
    {
        $owner = $this->applicant();
        $this->signIn(Student::factory()->create()->user);
        $body = ['opportunity_id' => $this->opportunity->id];
        $this->postJson(self::URL, $body)->assertUnprocessable()->assertJsonValidationErrors('cv');
        $this->signIn($owner->user);
        Storage::disk('local')->delete($owner->cv->file_path);
        $this->postJson(self::URL, $body)->assertUnprocessable()->assertJsonValidationErrors('cv');
        $this->assertNoSubmission();
    }

    public function test_closed_and_expired_opportunities_are_unavailable(): void
    {
        $this->applicant();
        foreach ([['status' => 'closed'], ['deadline' => today()->subDay()]] as $attributes) {
            $opportunity = Opportunity::factory()->create($attributes);
            $this->postJson(self::URL, ['opportunity_id' => $opportunity->id])
                ->assertUnprocessable()->assertJsonValidationErrors('opportunity_id');
        }
        $this->assertNoSubmission();
    }

    public function test_duplicate_is_blocked_for_every_status_but_other_pairs_are_allowed(): void
    {
        $this->applicant();
        $body = ['opportunity_id' => $this->opportunity->id];
        $this->postJson(self::URL, $body)->assertCreated();
        $original = Application::sole();
        foreach (['pending', 'under_review', 'accepted', 'rejected'] as $status) {
            $original->update(['status' => $status]);
            $this->postJson(self::URL, $body)->assertUnprocessable()->assertJsonValidationErrors('opportunity_id');
            $this->assertSame($status, $original->fresh()->status);
        }
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseCount('application_status_histories', 1);
        $this->postJson(self::URL, ['opportunity_id' => Opportunity::factory()->create()->id])->assertCreated();
        $this->applicant();
        $this->postJson(self::URL, $body)->assertCreated();
        $this->assertDatabaseCount('applications', 3);
        $this->assertDatabaseCount('application_status_histories', 3);
    }

    public function test_failed_history_insert_rolls_back_application(): void
    {
        $this->applicant();
        DB::statement("CREATE TRIGGER fail_history BEFORE INSERT ON application_status_histories
            BEGIN SELECT RAISE(ABORT, 'history failure'); END");
        $this->postJson(self::URL, ['opportunity_id' => $this->opportunity->id])->assertStatus(500);
        $this->assertNoSubmission();
    }
}

<?php

namespace Tests\Feature;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\Application;
use App\Models\Company;
use App\Models\Cv;
use App\Models\Opportunity;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CvTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
        Storage::fake('local');
    }

    // ---- Upload and replace ----

    public function test_student_uploads_a_pdf_cv(): void
    {
        $student = Student::factory()->create();

        $response = $this->signIn($student->user)
            ->post('/api/student/cv', ['cv' => $this->pdf('Sara CV.pdf', 300)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.file_name', 'Sara CV.pdf')
            ->assertJsonPath('data.file_size_kb', 300)
            ->assertJsonMissingPath('data.file_path');

        $cv = $student->fresh()->cv;
        $this->assertNotNull($response->json('data.uploaded_at'));
        $this->assertStringStartsWith('cvs/', $cv->file_path);
        $this->assertStringNotContainsString('Sara', $cv->file_path); // stored under a random name
        Storage::disk('local')->assertExists($cv->file_path);
    }

    public function test_uploading_again_replaces_the_old_cv_and_deletes_its_file(): void
    {
        $student = Student::factory()->create();
        $this->signIn($student->user)->post('/api/student/cv', ['cv' => $this->pdf('old.pdf')], ['Accept' => 'application/json'])->assertCreated();
        $oldPath = $student->fresh()->cv->file_path;

        $this->signIn($student->user)
            ->post('/api/student/cv', ['cv' => $this->pdf('new.pdf')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.file_name', 'new.pdf');

        $this->assertSame(1, Cv::where('student_id', $student->id)->count());
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($student->fresh()->cv->file_path);
    }

    public function test_profile_shows_the_uploaded_cv(): void
    {
        $student = Student::factory()->create();
        $this->signIn($student->user)->post('/api/student/cv', ['cv' => $this->pdf('My CV.pdf')], ['Accept' => 'application/json']);

        $this->signIn($student->user)
            ->getJson('/api/student/profile')
            ->assertJsonPath('data.cv.file_name', 'My CV.pdf')
            ->assertJsonMissingPath('data.cv.file_path');
    }

    public function test_cv_must_be_a_pdf(): void
    {
        $student = Student::factory()->create();

        $this->signIn($student->user)
            ->post('/api/student/cv', ['cv' => UploadedFile::fake()->create('cv.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cv' => 'Your CV must be a PDF file.']);

        // A non-PDF file renamed to .pdf is rejected too, because its contents are checked.
        $fake = $this->realFile('cv.pdf', "MZ\x90\x00 this is a program, not a pdf");
        $this->signIn($student->user)
            ->post('/api/student/cv', ['cv' => $fake], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cv');

        $this->assertNull($student->fresh()->cv);
    }

    public function test_cv_must_be_5_mb_or_smaller(): void
    {
        $student = Student::factory()->create();

        $this->signIn($student->user)
            ->post('/api/student/cv', ['cv' => $this->pdf('big.pdf', 5121)], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cv' => 'Your CV must be 5 MB or smaller.']);

        $this->signIn($student->user)
            ->post('/api/student/cv', ['cv' => $this->pdf('ok.pdf', 5120)], ['Accept' => 'application/json'])
            ->assertCreated();
    }

    public function test_cv_file_is_required(): void
    {
        $student = Student::factory()->create();

        $this->signIn($student->user)
            ->postJson('/api/student/cv', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cv' => 'Choose a PDF file to upload.']);
    }

    public function test_display_name_is_cleaned(): void
    {
        $student = Student::factory()->create();

        $this->signIn($student->user)
            ->post('/api/student/cv', ['cv' => $this->pdf('../../<script>CV.PDF')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.file_name', 'scriptCV.pdf');
    }

    // ---- Viewing (NFR-02) ----

    public function test_student_opens_their_own_cv(): void
    {
        $student = Student::factory()->create();
        $this->signIn($student->user)->post('/api/student/cv', ['cv' => $this->pdf('Sara.pdf')], ['Accept' => 'application/json']);

        $response = $this->signIn($student->user)->get('/api/student/cv')->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Sara.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_student_without_cv_gets_404(): void
    {
        $student = Student::factory()->create();

        $this->signIn($student->user)->getJson('/api/student/cv')->assertNotFound();
    }

    public function test_company_opens_cv_of_a_student_who_applied_to_it(): void
    {
        [$company, $application] = $this->applicationWithCv();

        $response = $this->signIn($company->user)->get("/api/company/applications/{$application->id}/cv")->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_other_company_cannot_open_the_cv(): void
    {
        [, $application] = $this->applicationWithCv();
        $otherCompany = Company::factory()->create();

        $this->signIn($otherCompany->user)->getJson("/api/company/applications/{$application->id}/cv")->assertForbidden();
    }

    public function test_other_students_and_guests_cannot_open_cvs(): void
    {
        [, $application] = $this->applicationWithCv();
        $otherStudent = Student::factory()->create();

        $this->signIn($otherStudent->user)->getJson("/api/company/applications/{$application->id}/cv")->assertForbidden();
        $this->signIn($otherStudent->user)->getJson('/api/student/cv')->assertNotFound(); // only ever their own

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/student/cv')->assertUnauthorized();
        $this->postJson('/api/student/cv')->assertUnauthorized();
        $this->getJson("/api/company/applications/{$application->id}/cv")->assertUnauthorized();
    }

    public function test_companies_cannot_upload_cvs(): void
    {
        $company = Company::factory()->create();

        $this->signIn($company->user)
            ->post('/api/student/cv', ['cv' => $this->pdf('x.pdf')], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_cv_files_are_not_publicly_reachable(): void
    {
        $student = Student::factory()->create();
        $this->signIn($student->user)->post('/api/student/cv', ['cv' => $this->pdf('Sara.pdf')], ['Accept' => 'application/json']);
        $path = $student->fresh()->cv->file_path;

        Storage::disk('public')->assertMissing($path);
        $this->assertFileDoesNotExist(public_path($path));
        $this->assertFileDoesNotExist(public_path('storage/'.$path));

        // Laravel's built-in /storage/{path} route for the private disk needs a signed link, so it does not serve the file.
        $this->app['auth']->forgetGuards();
        $response = $this->get('/storage/'.$path);
        $this->assertNotSame('application/pdf', $response->headers->get('Content-Type'));
    }

    // ---- Helpers ----

    /** A small file that really is a PDF (starts with %PDF), padded to $kb kilobytes. */
    private function pdf(string $name, int $kb = 20): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n";

        return $this->realFile($name, str_pad($content, $kb * 1024 - 6, ' ')."\n%%EOF");
    }

    /** A real temporary file, so Laravel checks its contents (not just its name) like a real upload. */
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @return array{0: Company, 1: Application} */
    private function applicationWithCv(): array
    {
        $company = Company::factory()->create();
        $opportunity = Opportunity::factory()->create(['company_id' => $company->id]);
        $student = Student::factory()->create();
        $this->signIn($student->user)->post('/api/student/cv', ['cv' => $this->pdf('Applicant.pdf')], ['Accept' => 'application/json'])->assertCreated();

        $application = Application::create([
            'student_id' => $student->id,
            'opportunity_id' => $opportunity->id,
            'submitted_at' => now(),
            'status' => 'pending',
            'status_updated_at' => now(),
        ]);
        $this->app['auth']->forgetGuards();

        return [$company, $application];
    }

    private function signIn(User $user): static
    {
        return $this->actingAs($user, 'web')
            ->withSession([ExpireIdleSession::LAST_ACTIVITY => now()->getTimestamp()]);
    }
}

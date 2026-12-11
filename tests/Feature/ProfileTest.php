<?php

namespace Tests\Feature;

use App\Http\Middleware\ExpireIdleSession;
use App\Models\Company;
use App\Models\Cv;
use App\Models\Skill;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
    }

    // ---- Student profile (FR-03) ----

    public function test_student_sees_their_own_profile(): void
    {
        $student = Student::factory()->create(['university' => 'University of Tripoli', 'major' => 'Software Engineering']);
        $student->skills()->create(['name' => 'Java']);
        Cv::create([
            'student_id' => $student->id,
            'file_name' => 'Sara_CV.pdf',
            'file_path' => 'cvs/abc.pdf',
            'file_size_kb' => 412,
            'uploaded_at' => now(),
        ]);

        $this->signIn($student->user)
            ->getJson('/api/student/profile')
            ->assertOk()
            ->assertJsonPath('data.full_name', $student->user->full_name)
            ->assertJsonPath('data.email', $student->user->email)
            ->assertJsonPath('data.university', 'University of Tripoli')
            ->assertJsonPath('data.major', 'Software Engineering')
            ->assertJsonPath('data.skills', ['Java'])
            ->assertJsonPath('data.interests', [])
            ->assertJsonPath('data.cv.file_name', 'Sara_CV.pdf')
            ->assertJsonMissingPath('data.cv.file_path');
    }

    public function test_student_updates_profile_skills_and_interests(): void
    {
        $student = Student::factory()->create();
        Skill::create(['name' => 'Python']);

        $this->signIn($student->user)
            ->putJson('/api/student/profile', [
                'full_name' => '  Sara Ahmed ',
                'university' => 'University of Tripoli',
                'major' => '',
                'skills' => ['Java', ' python ', 'JAVA', ''],
                'interests' => ['Web Development'],
            ])
            ->assertOk()
            ->assertJsonPath('data.full_name', 'Sara Ahmed')
            ->assertJsonPath('data.major', null)
            ->assertJsonPath('data.skills', ['Java', 'Python'])
            ->assertJsonPath('data.interests', ['Web Development']);

        $this->assertDatabaseHas('users', ['id' => $student->user_id, 'full_name' => 'Sara Ahmed']);
        $this->assertDatabaseHas('students', ['id' => $student->id, 'university' => 'University of Tripoli', 'major' => null]);
        $this->assertSame(2, Skill::count(), 'Existing skills are reused, ignoring upper/lower case.');
    }

    public function test_removing_skills_detaches_them(): void
    {
        $student = Student::factory()->create();
        $student->skills()->createMany([['name' => 'Java'], ['name' => 'SQL']]);

        $this->signIn($student->user)
            ->putJson('/api/student/profile', ['full_name' => 'Sara', 'skills' => ['SQL'], 'interests' => []])
            ->assertOk()
            ->assertJsonPath('data.skills', ['SQL']);

        $this->assertSame(1, $student->skills()->count());
    }

    public function test_student_profile_validation(): void
    {
        $student = Student::factory()->create();

        $this->signIn($student->user)
            ->putJson('/api/student/profile', [
                'full_name' => '',
                'university' => str_repeat('a', 256),
                'skills' => [str_repeat('b', 101)],
                'interests' => 'not a list',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['full_name', 'university', 'skills.0', 'interests']);
    }

    public function test_student_cannot_change_their_email(): void
    {
        $student = Student::factory()->create();
        $email = $student->user->email;

        $this->signIn($student->user)
            ->putJson('/api/student/profile', ['full_name' => 'Sara', 'email' => 'new@example.com'])
            ->assertOk();

        $this->assertSame($email, $student->user->fresh()->email);
    }

    // ---- Company profile (FR-04) ----

    public function test_representative_sees_their_company_profile(): void
    {
        $company = Company::factory()->create(['name' => 'NovaTech Solutions', 'location' => 'Tripoli, Libya']);

        $this->signIn($company->user)
            ->getJson('/api/company/profile')
            ->assertOk()
            ->assertJsonPath('data.name', 'NovaTech Solutions')
            ->assertJsonPath('data.location', 'Tripoli, Libya')
            ->assertJsonPath('data.representative.email', $company->user->email);
    }

    public function test_representative_updates_company_profile(): void
    {
        $company = Company::factory()->create();

        $this->signIn($company->user)
            ->putJson('/api/company/profile', [
                'name' => 'NovaTech Solutions',
                'industry' => 'Information Technology',
                'location' => 'Tripoli, Libya',
                'website' => 'www.novatech.example',
                'description' => 'We build software.',
            ])
            ->assertOk()
            ->assertJsonPath('data.website', 'https://www.novatech.example');

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'NovaTech Solutions',
            'industry' => 'Information Technology',
            'website' => 'https://www.novatech.example',
        ]);
    }

    public function test_company_profile_validation(): void
    {
        $company = Company::factory()->create();

        $this->signIn($company->user)
            ->putJson('/api/company/profile', ['name' => ' ', 'website' => 'not a website', 'description' => str_repeat('a', 2001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'website', 'description']);
    }

    // ---- Access rules (FR-02) ----

    public function test_guests_cannot_use_profile_endpoints(): void
    {
        $this->getJson('/api/student/profile')->assertUnauthorized();
        $this->putJson('/api/student/profile', [])->assertUnauthorized();
        $this->getJson('/api/company/profile')->assertUnauthorized();
        $this->putJson('/api/company/profile', [])->assertUnauthorized();
    }

    public function test_each_role_can_only_use_its_own_profile_endpoints(): void
    {
        $student = Student::factory()->create();
        $company = Company::factory()->create();

        $this->signIn($student->user)->getJson('/api/company/profile')->assertForbidden();
        $this->signIn($student->user)->putJson('/api/company/profile', ['name' => 'X'])->assertForbidden();
        $this->signIn($company->user)->getJson('/api/student/profile')->assertForbidden();
        $this->signIn($company->user)->putJson('/api/student/profile', ['full_name' => 'X'])->assertForbidden();
    }

    public function test_a_student_only_changes_their_own_profile(): void
    {
        $sara = Student::factory()->create(['major' => 'Software Engineering']);
        $other = Student::factory()->create(['major' => 'Medicine']);

        $this->signIn($sara->user)
            ->putJson('/api/student/profile', ['full_name' => 'Sara', 'major' => 'Networking'])
            ->assertOk();

        $this->assertSame('Medicine', $other->fresh()->major);
    }

    /** Log in like a real session (the idle-timeout middleware needs a last-activity time). */
    private function signIn(User $user): static
    {
        return $this->actingAs($user, 'web')
            ->withSession([ExpireIdleSession::LAST_ACTIVITY => now()->getTimestamp()]);
    }
}

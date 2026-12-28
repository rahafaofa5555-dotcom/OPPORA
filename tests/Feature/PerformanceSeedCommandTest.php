<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PerformanceSeedCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertSuccessful();
    }

    public function test_it_creates_opportunities_and_student_accounts(): void
    {
        $this->artisan('oppora:seed-performance', ['--opportunities' => 30, '--students' => 3, '--password' => 'perf-password'])
            ->assertSuccessful();

        $this->assertSame(30, Opportunity::count());
        $this->assertSame(27, Opportunity::where('status', 'open')->count());
        $student = User::where('email', 'perf-student-02@example.test')->firstOrFail();
        $this->assertSame('student', $student->role);
        $this->assertNotNull($student->student);
        $this->assertTrue(Hash::check('perf-password', $student->password));
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('oppora:seed-performance', ['--opportunities' => 5, '--students' => 1])->assertFailed();

        $this->assertSame(0, Opportunity::count());
        $this->assertSame(0, User::count());
    }
}

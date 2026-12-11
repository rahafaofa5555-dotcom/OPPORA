<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    // Column notation: name, declared type, optional nullable marker, optional default.
    private const COLUMNS = [
        'users' => 'id INTEGER,full_name VARCHAR(255),email VARCHAR(255),password VARCHAR(255),role VARCHAR(20),created_at DATETIME,updated_at DATETIME',
        'students' => 'id INTEGER,user_id INTEGER,university VARCHAR(255) ?,major VARCHAR(255) ?,created_at DATETIME,updated_at DATETIME',
        'companies' => 'id INTEGER,user_id INTEGER,name VARCHAR(255),industry VARCHAR(255) ?,location VARCHAR(255) ?,website VARCHAR(255) ?,description TEXT ?,created_at DATETIME,updated_at DATETIME',
        'cvs' => 'id INTEGER,student_id INTEGER,file_name VARCHAR(255),file_path VARCHAR(255),file_size_kb INTEGER,uploaded_at DATETIME,created_at DATETIME,updated_at DATETIME',
        'opportunities' => 'id INTEGER,company_id INTEGER,title VARCHAR(255),type VARCHAR(20),field VARCHAR(100),description TEXT,requirements TEXT,responsibilities TEXT,deadline DATE,status VARCHAR(10) open,posted_at DATETIME,created_at DATETIME,updated_at DATETIME',
        'applications' => 'id INTEGER,student_id INTEGER,opportunity_id INTEGER,submitted_at DATETIME,status VARCHAR(20) pending,status_updated_at DATETIME,created_at DATETIME,updated_at DATETIME',
        'application_status_histories' => 'id INTEGER,application_id INTEGER,old_status VARCHAR(20) ?,new_status VARCHAR(20),changed_by INTEGER ?,changed_at DATETIME',
        'skills' => 'id INTEGER,name VARCHAR(100),created_at DATETIME,updated_at DATETIME',
        'student_skill' => 'student_id INTEGER,skill_id INTEGER',
        'interests' => 'id INTEGER,name VARCHAR(100),created_at DATETIME,updated_at DATETIME',
        'student_interest' => 'student_id INTEGER,interest_id INTEGER',
    ];

    private const FRAMEWORK_TABLES = [
        'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations',
        'password_reset_tokens', 'sessions',
    ];

    private const FOREIGN_KEYS = [
        'students' => ['user_id' => 'users'],
        'companies' => ['user_id' => 'users'],
        'cvs' => ['student_id' => 'students'],
        'opportunities' => ['company_id' => 'companies'],
        'applications' => ['student_id' => 'students', 'opportunity_id' => 'opportunities'],
        'application_status_histories' => ['application_id' => 'applications', 'changed_by' => 'users'],
        'student_skill' => ['student_id' => 'students', 'skill_id' => 'skills'],
        'student_interest' => ['student_id' => 'students', 'interest_id' => 'interests'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
    }

    public function test_tables_match_the_documented_sqlite_schema(): void
    {
        $this->assertEqualsCanonicalizing(
            [...array_keys(self::COLUMNS), ...self::FRAMEWORK_TABLES],
            Schema::getTableListing(null, false),
        );
        $this->assertSame(1, DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        foreach (self::COLUMNS as $table => $columns) {
            $primaryKey = match ($table) {
                'student_skill' => ['student_id', 'skill_id'],
                'student_interest' => ['student_id', 'interest_id'],
                default => ['id'],
            };

            $expected = [];
            foreach (explode(',', $columns) as $definition) {
                [$name, $type, $modifier] = array_pad(explode(' ', $definition), 3, null);
                $position = array_search($name, $primaryKey, true);
                $expected[] = [
                    $name,
                    $type,
                    $modifier === '?' ? 0 : 1,
                    in_array($modifier, ['pending', 'open'], true) ? "'$modifier'" : null,
                    $position === false ? 0 : $position + 1,
                ];
            }

            $actual = array_map(
                fn ($column) => [$column->name, $column->type, $column->notnull, $column->dflt_value, $column->pk],
                DB::select("PRAGMA table_info('$table')"),
            );
            $this->assertSame($expected, $actual, $table);

            $foreignKeys = [];
            foreach (DB::select("PRAGMA foreign_key_list('$table')") as $key) {
                $foreignKeys[$key->from] = $key->table;
                $this->assertSame('id', $key->to, $table);
                $this->assertSame('NO ACTION', $key->on_delete, $table);
                $this->assertSame('NO ACTION', $key->on_update, $table);
            }
            $this->assertEquals(self::FOREIGN_KEYS[$table] ?? [], $foreignKeys, $table);
        }
    }

    public function test_migration_can_be_rolled_back_and_reapplied(): void
    {
        $this->seed();
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->assertEqualsCanonicalizing(
            ['users', ...self::FRAMEWORK_TABLES],
            Schema::getTableListing(null, false),
        );
        $this->assertTrue(Schema::hasColumns('users', ['name', 'email_verified_at', 'remember_token']));
        $this->assertFalse(Schema::hasColumn('users', 'role'));

        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasColumns('users', ['full_name', 'role']));
        $this->assertTrue(Schema::hasTable('student_interest'));
        $this->seed();
        $this->assertDatabaseCount('application_status_histories', 3);
    }

    public function test_upgrade_preserves_legacy_accounts_when_their_roles_are_unknown(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        DB::table('users')->insert([
            'name' => 'Legacy User',
            'email' => 'legacy@example.test',
            'password' => Hash::make('temporary-test-secret'),
        ]);
        DB::table('sessions')->insert([
            'id' => 'legacy-session',
            'user_id' => 1,
            'payload' => '',
            'last_activity' => 0,
        ]);

        try {
            $this->artisan('migrate')->run();
            $this->fail('Expected the upgrade to stop when legacy accounts have unknown roles.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('accounts without roles', $exception->getMessage());
        }

        $this->assertDatabaseHas('users', ['email' => 'legacy@example.test', 'name' => 'Legacy User']);
        $this->assertDatabaseHas('sessions', ['id' => 'legacy-session']);
        $this->assertFalse(Schema::hasTable('students'));
    }

    #[DataProvider('invalidRecords')]
    public function test_sqlite_rejects_invalid_records(string $table, array $overrides, string $error): void
    {
        $this->seed();
        $record = (array) DB::table($table)->first();
        unset($record['id']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($error);

        DB::table($table)->insert(array_replace($record, $overrides));
    }

    public static function invalidRecords(): array
    {
        return [
            'duplicate email' => ['users', [], 'UNIQUE constraint failed: users.email'],
            'unknown role' => ['users', ['email' => 'other@example.test', 'role' => 'unknown'], 'CHECK constraint failed: role'],
            'duplicate student user' => ['students', [], 'UNIQUE constraint failed: students.user_id'],
            'duplicate company user' => ['companies', [], 'UNIQUE constraint failed: companies.user_id'],
            'second CV' => ['cvs', ['file_path' => 'cvs/other.pdf'], 'UNIQUE constraint failed: cvs.student_id'],
            'duplicate skill name' => ['skills', [], 'UNIQUE constraint failed: skills.name'],
            'duplicate interest name' => ['interests', [], 'UNIQUE constraint failed: interests.name'],
            'duplicate skill pivot' => ['student_skill', [], 'UNIQUE constraint failed: student_skill.student_id, student_skill.skill_id'],
            'duplicate interest pivot' => ['student_interest', [], 'UNIQUE constraint failed: student_interest.student_id, student_interest.interest_id'],
            'duplicate application' => ['applications', [], 'UNIQUE constraint failed: applications.student_id, applications.opportunity_id'],
            'unknown opportunity type' => ['opportunities', ['type' => 'contract'], 'CHECK constraint failed: type'],
            'unknown opportunity status' => ['opportunities', ['status' => 'draft'], 'CHECK constraint failed: status'],
            'unknown application status' => ['applications', ['status' => 'draft'], 'CHECK constraint failed: status'],
            'unknown old status' => ['application_status_histories', ['old_status' => 'draft'], 'CHECK constraint failed: old_status'],
            'unknown new status' => ['application_status_histories', ['new_status' => 'draft'], 'CHECK constraint failed: new_status'],
            'missing company' => ['opportunities', ['company_id' => 9999], 'FOREIGN KEY constraint failed'],
            'missing history actor' => ['application_status_histories', ['changed_by' => 9999], 'FOREIGN KEY constraint failed'],
            'missing required timestamp' => ['application_status_histories', ['changed_at' => null], 'NOT NULL constraint failed: application_status_histories.changed_at'],
        ];
    }

    public function test_cv_path_is_unique_across_students(): void
    {
        $this->seed();
        $student = Student::factory()->create();
        $existingCv = DB::table('cvs')->first();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed: cvs.file_path');

        $student->cv()->create([
            'file_name' => $existingCv->file_name,
            'file_path' => $existingCv->file_path,
            'file_size_kb' => $existingCv->file_size_kb,
            'uploaded_at' => now(),
        ]);
    }

    public function test_factories_and_application_defaults_support_nullable_profiles(): void
    {
        $student = Student::factory()->create(['university' => null, 'major' => null]);
        $company = Company::factory()->create();
        $opportunity = Opportunity::factory()->for($company)->create();
        $application = $student->applications()->create([
            'opportunity_id' => $opportunity->id,
            'submitted_at' => now(),
            'status_updated_at' => now(),
        ])->refresh();

        $this->assertSame('student', $student->user->role);
        $this->assertSame('company', $company->user->role);
        $this->assertNull($student->university);
        $this->assertNull($student->major);
        $this->assertNull($student->cv);
        foreach (['industry', 'location', 'website', 'description'] as $column) {
            $this->assertNull($company->getAttribute($column));
        }

        $this->assertSame('pending', $application->status);
        $this->assertSame('open', $opportunity->refresh()->status);
        $this->assertInstanceOf(Carbon::class, $opportunity->deadline);
        $this->assertSame($opportunity->deadline->toDateString(), $opportunity->getRawOriginal('deadline'));

        $secret = 'factory-test-secret';
        $user = User::factory()->create(['password' => $secret]);
        $this->assertTrue(Hash::check($secret, $user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    public function test_fictional_seed_relationships_and_history_are_consistent(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('users', 2);
        foreach (array_diff(array_keys(self::COLUMNS), ['users', 'application_status_histories']) as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertDatabaseCount('application_status_histories', 3);
        foreach (User::all() as $user) {
            $this->assertNotSame('unknown', password_get_info($user->password)['algoName']);
        }

        $application = Application::firstOrFail();
        $student = $application->student;
        $opportunity = $application->opportunity;
        $company = $opportunity->company;
        $this->assertTrue($student->user->student->is($student));
        $this->assertTrue($company->user->company->is($company));
        $this->assertTrue($company->opportunities->sole()->is($opportunity));
        $this->assertTrue($student->cv->student->is($student));
        $this->assertInstanceOf(Carbon::class, $student->cv->uploaded_at);
        $this->assertInstanceOf(Carbon::class, $opportunity->posted_at);
        $this->assertTrue($student->applications->sole()->is($application));
        $this->assertTrue($opportunity->applications->sole()->is($application));
        $this->assertTrue($student->skills->sole()->students->sole()->is($student));
        $this->assertTrue($student->interests->sole()->students->sole()->is($student));
        $this->assertTrue($student->opportunities->sole()->is($opportunity));
        $this->assertTrue($opportunity->students->sole()->is($student));

        $history = $application->statusHistories()->orderBy('changed_at')->get();
        $this->assertSame([null, 'pending', 'under_review'], $history->pluck('old_status')->all());
        $this->assertSame(['pending', 'under_review', 'accepted'], $history->pluck('new_status')->all());
        $this->assertNull($history->first()->changedBy);
        $this->assertTrue($history->first()->changed_at->equalTo($application->submitted_at));
        $this->assertTrue($history->last()->changedBy->is($company->user));
        $this->assertTrue($history->last()->application->is($application));
        $this->assertCount(2, $company->user->statusHistories);
        $this->assertSame($application->status, $history->last()->new_status);
        $this->assertTrue($history->last()->changed_at->equalTo($application->status_updated_at));
    }
}

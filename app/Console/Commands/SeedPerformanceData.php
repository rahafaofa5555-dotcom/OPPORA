<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\User;
use Faker\Factory as Faker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Test data for the NFR-03 load test (1,000 opportunities, 50 students).
 * Never runs in production; needs the development dependencies (Faker).
 */
class SeedPerformanceData extends Command
{
    protected $signature = 'oppora:seed-performance
        {--opportunities=1000 : Opportunities to create}
        {--students=50 : Student accounts to create (perf-student-NN@example.test)}
        {--password= : Password for the student accounts (random if omitted)}';

    protected $description = 'Create load-test data for NFR-03 (refuses to run in production)';

    private const TITLES = [
        'Software Engineering Internship', 'Junior Web Developer', 'Data Analyst Intern',
        'Network Support Trainee', 'Cybersecurity Intern', 'Accounting Assistant',
        'Marketing Intern', 'Junior Mobile Developer', 'QA Tester Intern', 'IT Help Desk Trainee',
    ];

    private const FIELDS = [
        'Software Engineering', 'Computer Science', 'Information Systems', 'Networking', 'Cybersecurity',
        'Data Science', 'Electrical Engineering', 'Business Administration', 'Accounting and Finance', 'Marketing',
    ];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('oppora:seed-performance must not run in production.');

            return self::FAILURE;
        }

        if (! class_exists(Faker::class)) {
            $this->error('oppora:seed-performance needs the development dependencies (composer install without --no-dev).');

            return self::FAILURE;
        }

        $opportunities = max(0, (int) $this->option('opportunities'));
        $students = max(0, (int) $this->option('students'));
        $password = (string) ($this->option('password') ?: Str::password(16, symbols: false));

        DB::transaction(function () use ($opportunities, $students, $password): void {
            $companies = Company::factory()->count(20)->create();

            for ($i = 0; $i < $opportunities; $i++) {
                Opportunity::factory()->for($companies[$i % $companies->count()])->create([
                    'title' => self::TITLES[$i % count(self::TITLES)].' '.($i + 1),
                    'type' => $i % 3 === 0 ? 'entry_level_job' : 'internship',
                    'field' => self::FIELDS[$i % count(self::FIELDS)],
                    'status' => $i % 10 === 9 ? 'closed' : 'open',
                    'deadline' => today()->addDays(7 + $i % 60)->toDateString(),
                    'posted_at' => now()->subMinutes($i),
                ]);
            }

            for ($n = 1; $n <= $students; $n++) {
                $user = User::firstOrCreate(
                    ['email' => sprintf('perf-student-%02d@example.test', $n)],
                    ['full_name' => "Performance Student {$n}", 'password' => $password, 'role' => 'student'],
                );
                $user->student()->firstOrCreate([], ['university' => 'Example University', 'major' => 'Software Engineering']);
            }
        });

        $this->info("Created {$opportunities} opportunities across 20 companies and {$students} student account(s).");
        if (! $this->option('password') && $students > 0) {
            $this->line("Student password (shown once): {$password}");
        }

        return self::SUCCESS;
    }
}

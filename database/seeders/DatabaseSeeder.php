<?php

namespace Database\Seeders;

use App\Models\Interest;
use App\Models\Opportunity;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Demonstration data only: production always starts with an empty database.
        if (app()->isProduction()) {
            throw new RuntimeException('DatabaseSeeder creates demonstration data and must not run in production.');
        }

        DB::transaction(function () {
            $now = now()->startOfSecond();
            $studentUser = User::firstOrCreate(
                ['email' => 'student@example.test', 'role' => 'student'],
                ['full_name' => 'Example Student', 'password' => Str::random(32)],
            );
            $companyUser = User::firstOrCreate(
                ['email' => 'representative@example.test', 'role' => 'company'],
                ['full_name' => 'Example Representative', 'password' => Str::random(32)],
            );

            $student = $studentUser->student()->firstOrCreate([], [
                'university' => 'Example University',
                'major' => 'Software Engineering',
            ]);
            $company = $companyUser->company()->firstOrCreate([], [
                'name' => 'Example Software Studio',
                'industry' => 'Software',
            ]);

            $student->skills()->syncWithoutDetaching(Skill::firstOrCreate(['name' => 'PHP'])->id);
            $student->interests()->syncWithoutDetaching(Interest::firstOrCreate(['name' => 'Web Development'])->id);
            $student->cv()->firstOrCreate([], [
                'file_name' => 'example-cv.pdf',
                'file_path' => 'cvs/demo/student-example.pdf',
                'file_size_kb' => 128,
                'uploaded_at' => $now->copy()->subDays(7),
            ]);

            $opportunity = $company->opportunities()->firstOrCreate(
                ['title' => 'Software Engineering Internship'],
                Opportunity::factory()->for($company)->raw([
                    'posted_at' => $now->copy()->subDays(5),
                ]),
            );

            $application = $student->applications()->firstOrCreate(
                ['opportunity_id' => $opportunity->id],
                [
                    'submitted_at' => $now->copy()->subDays(3),
                    'status_updated_at' => $now,
                    'status' => 'accepted',
                ],
            );

            if ($application->wasRecentlyCreated) {
                $application->statusHistories()->createMany([
                    [
                        'old_status' => null,
                        'new_status' => 'pending',
                        'changed_by' => null,
                        'changed_at' => $application->submitted_at,
                    ],
                    [
                        'old_status' => 'pending',
                        'new_status' => 'under_review',
                        'changed_by' => $companyUser->id,
                        'changed_at' => $now->copy()->subDay(),
                    ],
                    [
                        'old_status' => 'under_review',
                        'new_status' => 'accepted',
                        'changed_by' => $companyUser->id,
                        'changed_at' => $now,
                    ],
                ]);
            }
        });
    }
}

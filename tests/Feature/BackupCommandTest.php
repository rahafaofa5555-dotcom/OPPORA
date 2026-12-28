<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Student;
use App\Support\BackupManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/*
 * NFR-05: a backup set is consistent (database snapshot + matching CV files),
 * verified, pruned within its disk budget, and restorable.
 */
class BackupCommandTest extends TestCase
{
    private string $backupRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupRoot = storage_path('framework/testing/backups-'.uniqid());
        config([
            'oppora.backups.path' => $this->backupRoot,
            'oppora.backups.keep' => 7,
            'oppora.backups.min_keep' => 3,
            'oppora.backups.max_mb' => 300,
            'app.maintenance.driver' => 'cache',
            'app.maintenance.store' => 'array',
        ]);

        $this->artisan('migrate')->assertSuccessful();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->backupRoot);

        parent::tearDown();
    }

    public function test_a_backup_set_holds_a_matching_snapshot_and_every_cv(): void
    {
        $this->studentWithCv('cvs/first.pdf', 'first');
        $this->studentWithCv('cvs/second.pdf', 'second');

        $this->artisan('oppora:backup')->assertSuccessful();

        $sets = BackupManager::fromConfig()->sets();
        $this->assertCount(1, $sets);
        $manifest = json_decode(file_get_contents($sets[0].'/manifest.json'), true);

        $this->assertSame(2, $manifest['database']['row_counts']['cvs']);
        $this->assertSame(2, $manifest['database']['row_counts']['users']);
        $this->assertSame(['cvs/first.pdf', 'cvs/second.pdf'], array_column($manifest['files'], 'path'));
        $this->assertSame(hash('sha256', '%PDF-1.4 first'), $manifest['files'][0]['sha256']);
        $this->assertFileExists($sets[0].'/files/cvs/second.pdf');
        $this->assertSame($manifest, BackupManager::fromConfig()->verify($sets[0]));
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_a_missing_cv_file_fails_the_backup_and_keeps_no_set(): void
    {
        $this->studentWithCv('cvs/present.pdf', 'present');
        $this->studentWithCv('cvs/gone.pdf', 'gone');
        Storage::disk('local')->delete('cvs/gone.pdf');

        $this->artisan('oppora:backup')->assertFailed();

        $this->assertSame([], BackupManager::fromConfig()->sets());
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_a_tampered_set_fails_verification(): void
    {
        $this->studentWithCv('cvs/file.pdf', 'original');
        $this->artisan('oppora:backup')->assertSuccessful();
        $set = BackupManager::fromConfig()->sets()[0];

        file_put_contents($set.'/files/cvs/file.pdf', 'changed');

        $this->expectExceptionMessage('does not match its checksum');
        BackupManager::fromConfig()->verify($set);
    }

    public function test_old_sets_are_pruned_to_the_configured_number(): void
    {
        $this->studentWithCv('cvs/file.pdf', 'content');

        foreach (range(1, 4) as $run) {
            $this->artisan('oppora:backup', ['--keep' => 2])->assertSuccessful();
            $this->travel(1)->minutes();
        }

        $this->assertCount(2, BackupManager::fromConfig()->sets());
    }

    public function test_retention_drops_to_the_minimum_when_over_the_disk_budget(): void
    {
        config(['oppora.backups.max_mb' => 0, 'oppora.backups.min_keep' => 1]);
        $this->studentWithCv('cvs/file.pdf', 'content');

        foreach (range(1, 3) as $run) {
            $this->artisan('oppora:backup');
            $this->travel(1)->minutes();
        }

        $this->artisan('oppora:backup')
            ->expectsOutputToContain('exceeded OPPORA_BACKUP_MAX_MB')
            ->assertSuccessful();
        $this->assertCount(1, BackupManager::fromConfig()->sets());
    }

    public function test_a_site_already_in_maintenance_stays_in_maintenance(): void
    {
        $this->app->maintenanceMode()->activate(['retry' => 60]);

        $this->artisan('oppora:backup')->assertSuccessful();

        $this->assertTrue($this->app->isDownForMaintenance());
    }

    public function test_restore_brings_back_the_database_and_cv_files(): void
    {
        $database = storage_path('framework/testing/restore-'.uniqid().'.sqlite');
        touch($database);
        config(['database.connections.sqlite.database' => $database]);
        DB::purge('sqlite');
        $this->artisan('migrate')->assertSuccessful();

        try {
            $kept = $this->studentWithCv('cvs/kept.pdf', 'kept');
            $this->artisan('oppora:backup')->assertSuccessful();
            $this->travel(1)->minutes();

            // Data changes after the backup, and a CV file is lost.
            $this->studentWithCv('cvs/later.pdf', 'later');
            Storage::disk('local')->delete('cvs/kept.pdf');

            $this->artisan('oppora:restore', ['set' => 'latest'])
                ->expectsConfirmation('Replace the live database with backup '.basename(BackupManager::fromConfig()->sets()[0]).'? Everyone will be signed out.', 'yes')
                ->assertSuccessful();

            $this->assertSame(1, Cv::count());
            $this->assertSame($kept->id, Cv::first()->student_id);
            Storage::disk('local')->assertExists('cvs/kept.pdf');
            $this->assertSame('%PDF-1.4 kept', Storage::disk('local')->get('cvs/kept.pdf'));
            $this->assertCount(1, glob($this->backupRoot.'/pre-restore/*.sqlite'), 'A safety copy is taken before restoring.');
            $this->assertFalse($this->app->isDownForMaintenance());
        } finally {
            DB::disconnect('sqlite');
            File::delete([$database, $database.'.restoring']);
        }
    }

    public function test_restore_can_be_cancelled_without_changes(): void
    {
        $database = storage_path('framework/testing/restore-'.uniqid().'.sqlite');
        touch($database);
        config(['database.connections.sqlite.database' => $database]);
        DB::purge('sqlite');
        $this->artisan('migrate')->assertSuccessful();

        try {
            $this->studentWithCv('cvs/file.pdf', 'content');
            $this->artisan('oppora:backup')->assertSuccessful();
            $this->studentWithCv('cvs/newer.pdf', 'newer');

            $this->artisan('oppora:restore', ['set' => 'latest'])
                ->expectsConfirmation('Replace the live database with backup '.basename(BackupManager::fromConfig()->sets()[0]).'? Everyone will be signed out.', 'no')
                ->assertFailed();

            $this->assertSame(2, Cv::count());
        } finally {
            DB::disconnect('sqlite');
            File::delete($database);
        }
    }

    public function test_max_age_skips_a_backup_while_the_newest_set_is_recent(): void
    {
        $this->studentWithCv('cvs/file.pdf', 'content');
        $this->artisan('oppora:backup')->assertSuccessful();

        $this->travel(10)->hours();
        $this->artisan('oppora:backup', ['--max-age' => 20])
            ->expectsOutputToContain('Skipped')
            ->assertSuccessful();
        $this->assertCount(1, BackupManager::fromConfig()->sets());

        $this->travel(11)->hours();
        $this->artisan('oppora:backup', ['--max-age' => 20])->assertSuccessful();
        $this->assertCount(2, BackupManager::fromConfig()->sets());
    }

    public function test_the_hourly_schedule_runs_the_backup_with_max_age(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('oppora:backup --max-age=20')
            ->assertSuccessful();

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'oppora:backup --max-age=20'));
        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
    }

    public function test_a_fresh_database_without_tables_is_skipped_cleanly(): void
    {
        $database = storage_path('framework/testing/fresh-'.uniqid().'.sqlite');
        touch($database);
        config(['database.connections.sqlite.database' => $database]);
        DB::purge('sqlite');

        try {
            $this->artisan('oppora:backup', ['--max-age' => 20, '--no-maintenance' => true])
                ->expectsOutputToContain('no tables yet')
                ->assertSuccessful();

            $this->assertSame([], BackupManager::fromConfig()->sets());
            $this->assertSame([], glob($this->backupRoot.'/*') ?: []);
        } finally {
            DB::disconnect('sqlite');
            File::delete($database);
        }
    }

    public function test_a_tampered_set_is_refused_and_the_live_data_is_untouched(): void
    {
        $database = $this->useFileDatabase();

        try {
            $this->studentWithCv('cvs/file.pdf', 'content');
            $this->artisan('oppora:backup')->assertSuccessful();
            $set = BackupManager::fromConfig()->sets()[0];
            $this->studentWithCv('cvs/newer.pdf', 'newer');
            file_put_contents($set.'/files/cvs/file.pdf', 'tampered');

            $this->artisan('oppora:restore', ['set' => 'latest', '--force' => true])
                ->expectsOutputToContain('does not match its checksum')
                ->assertFailed();

            $this->assertSame(2, Cv::count());
            $this->assertFalse($this->app->isDownForMaintenance());
        } finally {
            $this->dropFileDatabase($database);
        }
    }

    public function test_a_restore_that_fails_midway_rolls_the_database_back(): void
    {
        $database = $this->useFileDatabase();

        try {
            $this->studentWithCv('cvs/kept.pdf', 'kept');
            $this->artisan('oppora:backup')->assertSuccessful();
            $this->travel(1)->minutes();
            $this->studentWithCv('cvs/later.pdf', 'later');

            // Make the CV copy step fail: a plain file now sits where the cvs folder was.
            Storage::disk('local')->deleteDirectory('cvs');
            file_put_contents(Storage::disk('local')->path('cvs'), 'not a folder');

            $this->artisan('oppora:restore', ['set' => 'latest', '--force' => true])
                ->expectsOutputToContain('rolled back to the safety copy')
                ->assertFailed();

            // The database is exactly as it was before the restore was attempted.
            $this->assertSame(2, Cv::count());
            $this->assertSame(2, DB::table('users')->count());
            $this->assertFalse($this->app->isDownForMaintenance());
            $this->assertFileDoesNotExist($database.'.restoring');
        } finally {
            @unlink(Storage::disk('local')->path('cvs'));
            $this->dropFileDatabase($database);
        }
    }

    public function test_a_failed_restore_puts_cv_files_back_exactly_as_they_were(): void
    {
        $database = $this->useFileDatabase();
        $disk = Storage::disk('local');

        try {
            // Backup order of files = CV ids: overwritten.pdf, recreated.pdf, blocked.pdf.
            $this->studentWithCv('cvs/overwritten.pdf', 'backup copy');
            $this->studentWithCv('cvs/recreated.pdf', 'backup copy');
            $this->studentWithCv('cvs/blocked.pdf', 'backup copy');
            $this->artisan('oppora:backup')->assertSuccessful();
            $this->travel(1)->minutes();

            // Live state before the restore attempt.
            $this->studentWithCv('cvs/later.pdf', 'later');
            $disk->put('cvs/overwritten.pdf', 'changed since the backup');
            $disk->delete('cvs/recreated.pdf');
            $disk->delete('cvs/blocked.pdf');
            mkdir($disk->path('cvs/blocked.pdf')); // a folder in the way makes the third copy fail
            $before = $this->snapshotOfCvFolder();

            $this->artisan('oppora:restore', ['set' => 'latest', '--force' => true])
                ->expectsOutputToContain('database and CV files were rolled back')
                ->assertFailed();

            // Files: the restore wrote overwritten.pdf and recreated.pdf before failing; both are undone.
            $this->assertSame($before, $this->snapshotOfCvFolder());
            $this->assertSame('changed since the backup', $disk->get('cvs/overwritten.pdf'));
            $disk->assertMissing('cvs/recreated.pdf');

            // Database: still the four CV rows from before the attempt.
            $this->assertSame(4, Cv::count());
            $this->assertSame(4, DB::table('users')->count());
            $this->assertFalse($this->app->isDownForMaintenance());
        } finally {
            @rmdir($disk->path('cvs/blocked.pdf'));
            $this->dropFileDatabase($database);
        }
    }

    /** @return array<string, string> Every file in the CV folder with its checksum. */
    private function snapshotOfCvFolder(): array
    {
        $files = [];
        foreach (Storage::disk('local')->allFiles('cvs') as $path) {
            $files[$path] = hash('sha256', Storage::disk('local')->get($path));
        }
        ksort($files);

        return $files;
    }

    private function useFileDatabase(): string
    {
        $database = storage_path('framework/testing/restore-'.uniqid().'.sqlite');
        touch($database);
        config(['database.connections.sqlite.database' => $database]);
        DB::purge('sqlite');
        $this->artisan('migrate')->assertSuccessful();

        return $database;
    }

    private function dropFileDatabase(string $database): void
    {
        DB::disconnect('sqlite');
        File::delete([$database, $database.'.restoring']);
    }

    private function studentWithCv(string $path, string $content): Student
    {
        $student = Student::factory()->create();
        Storage::disk('local')->put($path, '%PDF-1.4 '.$content);
        Cv::create([
            'student_id' => $student->id,
            'file_name' => basename($path),
            'file_path' => $path,
            'file_size_kb' => 1,
            'uploaded_at' => now(),
        ]);

        return $student;
    }
}

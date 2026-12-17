<?php

namespace App\Console\Commands;

use App\Support\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BackupData extends Command
{
    protected $signature = 'oppora:backup
        {--keep= : Number of backup sets to keep (default from OPPORA_BACKUP_KEEP)}
        {--no-maintenance : Do not pause the site while copying}
        {--max-age= : Skip if the newest backup set is younger than this many hours}';

    protected $description = 'Create a consistent backup set: SQLite snapshot, CV files and a verified manifest';

    public function handle(): int
    {
        $manager = BackupManager::fromConfig();

        if (! Schema::hasTable('users')) {
            $this->info('Skipped: the database has no tables yet (fresh install; migrations have not run).');

            return self::SUCCESS;
        }

        if ($this->option('max-age') !== null && ($age = $manager->newestAgeInHours()) !== null && $age < (float) $this->option('max-age')) {
            $this->info(sprintf('Skipped: the newest backup set is %.1f hours old (limit %s hours).', $age, $this->option('max-age')));

            return self::SUCCESS;
        }

        $pause = ! $this->option('no-maintenance') && ! app()->isDownForMaintenance();
        $started = microtime(true);

        if ($pause) {
            app()->maintenanceMode()->activate($this->maintenancePayload());
        }

        try {
            $result = $manager->create();
        } catch (Throwable $e) {
            Log::error('oppora:backup failed', ['error' => $e->getMessage()]);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($pause) {
                app()->maintenanceMode()->deactivate();
            }
        }

        $prune = $manager->prune(
            (int) ($this->option('keep') ?? config('oppora.backups.keep')),
            (int) config('oppora.backups.min_keep'),
            (int) config('oppora.backups.max_mb'),
        );

        $manifest = $result['manifest'];
        $summary = sprintf(
            'Backup %s created and verified in %.2fs: %d users, %d applications, %d CV file(s) (%d hard-linked). '
            .'%d set(s) kept, %s MB used.',
            $manifest['name'], microtime(true) - $started,
            $manifest['database']['row_counts']['users'], $manifest['database']['row_counts']['applications'],
            count($manifest['files']), $manifest['hard_linked_files'], $prune['kept'], $prune['megabytes'],
        );

        $this->info($summary);
        Log::info('oppora:backup '.$summary, ['deleted' => $prune['deleted']]);

        if ($prune['reduced']) {
            $warning = 'Backups exceeded OPPORA_BACKUP_MAX_MB, so only the newest '.$prune['kept'].' set(s) were kept.';
            $this->warn($warning);
            Log::warning('oppora:backup '.$warning);
        }

        return self::SUCCESS;
    }

    /** The same payload `php artisan down --retry=60` stores. */
    private function maintenancePayload(): array
    {
        return ['except' => [], 'redirect' => null, 'retry' => 60, 'refresh' => null, 'secret' => null, 'status' => 503, 'template' => null];
    }
}

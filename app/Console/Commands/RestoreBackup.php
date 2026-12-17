<?php

namespace App\Console\Commands;

use App\Support\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RestoreBackup extends Command
{
    protected $signature = 'oppora:restore
        {set : Backup folder name, or "latest"}
        {--force : Skip the confirmation prompt}';

    protected $description = 'Restore the database and CV files from a verified backup set (takes a safety copy of the current database first)';

    public function handle(): int
    {
        $manager = BackupManager::fromConfig();
        $started = microtime(true);

        try {
            $set = $manager->find($this->argument('set'));
            $manager->verify($set);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Replace the live database with backup '.basename($set).'? Everyone will be signed out.')) {
            $this->line('Restore cancelled. Nothing was changed.');

            return self::FAILURE;
        }

        $wasDown = app()->isDownForMaintenance();
        if (! $wasDown) {
            app()->maintenanceMode()->activate($this->maintenancePayload());
        }

        try {
            $safety = $manager->snapshotDatabase();
            $this->line('Safety copy of the current database: '.$safety);

            $result = $manager->restore($set, $safety);
        } catch (Throwable $e) {
            Log::error('oppora:restore failed', ['set' => basename($set), 'error' => $e->getMessage()]);
            $this->error('Restore failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if (! $wasDown) {
                app()->maintenanceMode()->deactivate();
            }
        }

        $summary = sprintf(
            'Restored %s in %.2fs: row counts verified, %d CV file(s) put back.',
            basename($set), microtime(true) - $started, $result['restored_files'],
        );
        $this->info($summary);
        Log::info('oppora:restore '.$summary);

        return self::SUCCESS;
    }

    /** The same payload `php artisan down --retry=60` stores. */
    private function maintenancePayload(): array
    {
        return ['except' => [], 'redirect' => null, 'retry' => 60, 'refresh' => null, 'secret' => null, 'status' => 503, 'template' => null];
    }
}

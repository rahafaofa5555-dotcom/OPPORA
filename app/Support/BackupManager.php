<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Throwable;

/*
 * Consistent backups for NFR-05.
 *
 * Each set is one folder holding a SQLite snapshot (VACUUM INTO), a copy of
 * every CV file the snapshot refers to, and manifest.json with row counts and
 * SHA-256 checksums. A set is only kept if every check passes. CV files never
 * change after upload, so unchanged files are hard-linked to the previous set.
 */
class BackupManager
{
    public const TABLES = [
        'users', 'students', 'companies', 'cvs', 'opportunities', 'applications',
        'application_status_histories', 'skills', 'student_skill', 'interests', 'student_interest',
    ];

    public function __construct(private readonly string $root) {}

    public static function fromConfig(): self
    {
        return new self((string) config('oppora.backups.path'));
    }

    public function root(): string
    {
        return $this->root;
    }

    /** @return list<string> Complete backup sets, oldest first. */
    public function sets(): array
    {
        if (! is_dir($this->root)) {
            return [];
        }

        $sets = array_filter(
            glob($this->root.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [],
            fn (string $dir): bool => ! str_ends_with($dir, '.partial') && is_file($dir.'/manifest.json'),
        );
        sort($sets);

        return array_values($sets);
    }

    /** Hours since the newest complete set was created, or null if there is none. */
    public function newestAgeInHours(): ?float
    {
        $sets = $this->sets();
        if ($sets === []) {
            return null;
        }

        $manifest = json_decode((string) @file_get_contents(end($sets).'/manifest.json'), true);
        $created = is_array($manifest) ? ($manifest['created_at'] ?? null) : null;

        return $created === null ? null : abs(now()->diffInSeconds($created)) / 3600;
    }

    public function find(string $name): string
    {
        $sets = $this->sets();

        if ($name === 'latest') {
            return $sets === [] ? throw new RuntimeException('There are no backup sets yet.') : end($sets);
        }

        foreach ($sets as $set) {
            if (basename($set) === $name) {
                return $set;
            }
        }

        throw new RuntimeException("Backup set \"{$name}\" was not found.");
    }

    /** @return array{path: string, manifest: array<string, mixed>} */
    public function create(): array
    {
        $connection = $this->sqlite();
        File::ensureDirectoryExists($this->root);

        $name = now()->format('Y-m-d_His');
        $final = $this->root.DIRECTORY_SEPARATOR.$name;
        if (file_exists($final) || file_exists($final.'.partial')) {
            throw new RuntimeException("A backup named {$name} already exists. Try again in a second.");
        }

        $work = $final.'.partial';
        File::ensureDirectoryExists($work.'/files');
        $sets = $this->sets();
        $previous = $sets === [] ? null : end($sets);

        $snapshot = $work.'/database.sqlite';
        $connection->statement('VACUUM INTO '.$connection->getPdo()->quote($snapshot));

        [$counts, $paths] = $this->readSnapshot($snapshot);

        $disk = Storage::disk('local');
        $files = [];
        $missing = [];
        $linked = 0;

        foreach ($paths as $path) {
            $relative = $this->safeRelativePath($path);
            $source = $relative === null ? null : $disk->path($relative);

            if ($source === null || ! is_file($source)) {
                $missing[] = $path;

                continue;
            }

            $target = $work.'/files/'.$relative;
            File::ensureDirectoryExists(dirname($target));
            $hash = hash_file('sha256', $source);
            $prior = $previous === null ? null : $previous.'/files/'.$relative;

            if ($prior !== null && is_file($prior) && filesize($prior) === filesize($source)
                && hash_file('sha256', $prior) === $hash && @link($prior, $target)) {
                $linked++;
            } elseif (! copy($source, $target)) {
                throw new RuntimeException("Could not copy {$relative} into the backup.");
            }

            $files[] = ['path' => $relative, 'bytes' => filesize($source), 'sha256' => $hash];
        }

        $manifest = [
            'format' => 1,
            'name' => $name,
            'created_at' => now()->toIso8601String(),
            'app_env' => app()->environment(),
            'database' => [
                'file' => 'database.sqlite',
                'bytes' => filesize($snapshot),
                'sha256' => hash_file('sha256', $snapshot),
                'row_counts' => $counts,
            ],
            'files' => $files,
            'missing_files' => $missing,
            'hard_linked_files' => $linked,
        ];
        file_put_contents($work.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        if ($missing !== []) {
            throw new RuntimeException(
                'Backup incomplete: '.count($missing).' CV file(s) referenced by the database are missing. '
                ."The partial set was kept for inspection at {$work}."
            );
        }

        $this->verify($work);

        if (! rename($work, $final)) {
            throw new RuntimeException("Could not finalise the backup set {$name}.");
        }

        return ['path' => $final, 'manifest' => $manifest];
    }

    /**
     * Check a set against its manifest: database checksum and row counts, and
     * every CV the snapshot refers to present with a matching checksum.
     *
     * @return array<string, mixed> The manifest.
     */
    public function verify(string $set): array
    {
        $manifest = json_decode((string) @file_get_contents($set.'/manifest.json'), true);
        if (! is_array($manifest) || ($manifest['format'] ?? null) !== 1) {
            throw new RuntimeException('The backup manifest is missing or unreadable.');
        }

        $snapshot = $set.'/database.sqlite';
        if (! is_file($snapshot) || hash_file('sha256', $snapshot) !== $manifest['database']['sha256']) {
            throw new RuntimeException('The database snapshot does not match its checksum.');
        }

        [$counts, $paths] = $this->readSnapshot($snapshot);
        if ($counts !== $manifest['database']['row_counts']) {
            throw new RuntimeException('The database snapshot row counts do not match the manifest.');
        }

        $listed = array_column($manifest['files'], 'sha256', 'path');
        foreach ($paths as $path) {
            $relative = $this->safeRelativePath($path);
            $file = $relative === null ? null : $set.'/files/'.$relative;

            if ($file === null || ! isset($listed[$relative]) || ! is_file($file) || hash_file('sha256', $file) !== $listed[$relative]) {
                throw new RuntimeException("CV file {$path} is missing from the backup or does not match its checksum.");
            }
        }

        return $manifest;
    }

    /**
     * A plain consistent copy of the live database, taken before a restore.
     * It does not depend on the CV files, so it works even when files are missing.
     */
    public function snapshotDatabase(): string
    {
        $connection = $this->sqlite();
        $folder = $this->root.DIRECTORY_SEPARATOR.'pre-restore';
        File::ensureDirectoryExists($folder);

        $target = $folder.DIRECTORY_SEPARATOR.now()->format('Y-m-d_His').'.sqlite';
        if (file_exists($target)) {
            throw new RuntimeException('A pre-restore snapshot was taken in this second already. Try again.');
        }

        $connection->statement('VACUUM INTO '.$connection->getPdo()->quote($target));

        // Keep the newest 3 safety copies, each with its folder of replaced CV files.
        $snapshots = glob($folder.DIRECTORY_SEPARATOR.'*.sqlite') ?: [];
        sort($snapshots);
        foreach (array_slice($snapshots, 0, max(0, count($snapshots) - 3)) as $old) {
            File::delete($old);
            File::deleteDirectory(substr($old, 0, -strlen('.sqlite')).'-files');
        }

        return $target;
    }

    /**
     * Replace the live database with a verified snapshot and put back any CV
     * file that is missing or changed. Newer CV files are left in place.
     *
     * If anything fails after the database was replaced and $rollbackFrom
     * names a safety copy, everything is put back as it was before the
     * restore: the database from the safety copy, CV files the restore added
     * are removed, and CV files it overwrote get their previous content back
     * (kept next to the safety copy before each overwrite).
     *
     * @return array{restored_files: int, manifest: array<string, mixed>}
     */
    public function restore(string $set, ?string $rollbackFrom = null): array
    {
        $manifest = $this->verify($set);
        $connection = $this->sqlite();
        $live = $connection->getDatabaseName();

        if ($live === ':memory:' || ! is_file($live)) {
            throw new RuntimeException('Restore needs a file-based SQLite database.');
        }

        $this->replaceLiveDatabase($connection, $set.'/database.sqlite', $manifest['database']['sha256']);

        $stash = $rollbackFrom === null ? null : substr($rollbackFrom, 0, -strlen('.sqlite')).'-files';
        $created = [];
        $replaced = [];

        try {
            $disk = Storage::disk('local');
            $restored = 0;
            foreach ($manifest['files'] as $file) {
                $target = $disk->path($file['path']);

                if (is_file($target) && hash_file('sha256', $target) === $file['sha256']) {
                    continue;
                }

                if (is_file($target) && $stash !== null) {
                    $previous = $stash.'/'.$file['path'];
                    File::ensureDirectoryExists(dirname($previous));
                    if (! copy($target, $previous)) {
                        throw new RuntimeException("Could not keep the current copy of {$file['path']} before restoring it.");
                    }
                    $replaced[$target] = $previous;
                } elseif (! file_exists($target)) {
                    $created[] = $target;
                }

                File::ensureDirectoryExists(dirname($target));
                if (! copy($set.'/files/'.$file['path'], $target)) {
                    throw new RuntimeException("Could not restore CV file {$file['path']}.");
                }
                $restored++;
            }

            foreach (self::TABLES as $table) {
                if (DB::table($table)->count() !== $manifest['database']['row_counts'][$table]) {
                    throw new RuntimeException("Restored table {$table} does not match the backup row count.");
                }
            }
        } catch (Throwable $e) {
            if ($rollbackFrom === null) {
                throw $e;
            }

            foreach ($created as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            foreach ($replaced as $target => $previous) {
                if (! copy($previous, $target)) {
                    throw new RuntimeException("Restore failed and CV file {$target} could not be put back from {$previous}.", 0, $e);
                }
            }
            $this->replaceLiveDatabase($connection, $rollbackFrom, hash_file('sha256', $rollbackFrom));

            throw new RuntimeException('Restore failed, so the database and CV files were rolled back to the safety copy. Cause: '.$e->getMessage(), 0, $e);
        }

        return ['restored_files' => $restored, 'manifest' => $manifest];
    }

    /** Copy a snapshot next to the live file, check it, then swap it in with one rename. */
    private function replaceLiveDatabase(Connection $connection, string $source, string $sha256): void
    {
        $live = $connection->getDatabaseName();
        $incoming = $live.'.restoring';

        if (! copy($source, $incoming) || hash_file('sha256', $incoming) !== $sha256) {
            @unlink($incoming);

            throw new RuntimeException('Could not stage the database snapshot for restore. The live database was not changed.');
        }

        DB::disconnect($connection->getName());
        if (! rename($incoming, $live)) {
            DB::reconnect($connection->getName());

            throw new RuntimeException('Could not replace the live database file. The live database was not changed.');
        }
        DB::reconnect($connection->getName());
    }

    /**
     * Keep the newest $keep sets. If the backup folder is larger than $maxMb,
     * keep only $minKeep sets instead.
     *
     * @return array{kept: int, deleted: list<string>, megabytes: float, reduced: bool}
     */
    public function prune(int $keep, int $minKeep, int $maxMb): array
    {
        $keep = max(1, $keep);
        $reduced = false;

        if ($this->usageMegabytes() > $maxMb && $keep > $minKeep) {
            $keep = max(1, $minKeep);
            $reduced = true;
        }

        $sets = $this->sets();
        $deleted = [];
        while (count($sets) > $keep) {
            $oldest = array_shift($sets);
            File::deleteDirectory($oldest);
            $deleted[] = basename($oldest);
        }

        return ['kept' => count($sets), 'deleted' => $deleted, 'megabytes' => $this->usageMegabytes(), 'reduced' => $reduced];
    }

    /** Disk used by the backup folder; hard-linked files are counted once where the system reports inodes. */
    public function usageMegabytes(): float
    {
        if (! is_dir($this->root)) {
            return 0.0;
        }

        $seen = [];
        $bytes = 0;
        foreach (File::allFiles($this->root) as $file) {
            $stat = @stat($file->getPathname());
            $key = $stat && $stat['ino'] ? $stat['dev'].':'.$stat['ino'] : $file->getPathname();

            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $bytes += $file->getSize();
            }
        }

        return round($bytes / 1048576, 2);
    }

    private function sqlite(): Connection
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('OPPORA backups support the SQLite database only.');
        }

        return $connection;
    }

    /** @return array{0: array<string, int>, 1: list<string>} Row counts and CV paths. */
    private function readSnapshot(string $snapshot): array
    {
        $pdo = new PDO('sqlite:'.$snapshot);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $counts = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = (int) $pdo->query('select count(*) from "'.$table.'"')->fetchColumn();
        }
        $paths = $pdo->query('select file_path from cvs order by id')->fetchAll(PDO::FETCH_COLUMN);

        return [$counts, array_map('strval', $paths)];
    }

    private function safeRelativePath(string $path): ?string
    {
        $relative = ltrim(str_replace('\\', '/', $path), '/');

        return $relative === '' || str_contains($relative, '..') ? null : $relative;
    }
}

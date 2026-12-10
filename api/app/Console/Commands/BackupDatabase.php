<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackupDatabase extends Command
{
    /**
     * @var string
     */
    protected $signature = 'database:backup {--keep=7 : Number of backups to retain}';

    /**
     * @var string
     */
    protected $description = 'Create a consistent SQLite backup and prune old copies';

    public function handle(): int
    {
        $connection = config('database.default');
        $configuration = config("database.connections.{$connection}");

        if (($configuration['driver'] ?? null) !== 'sqlite') {
            $this->error('database:backup only supports the SQLite driver.');

            return self::FAILURE;
        }

        $database = $configuration['database'] ?? null;

        if (! is_string($database) || $database === ':memory:' || ! file_exists($database)) {
            $this->error("SQLite database not found at {$database}.");

            return self::FAILURE;
        }

        $directory = dirname($database).'/backups';

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            $this->error("Cannot create the backup directory {$directory}.");

            return self::FAILURE;
        }

        $target = $directory.'/database-'.now()->format('Ymd-His').'.sqlite';

        // VACUUM INTO produces a consistent copy even while the API is writing.
        $escaped = str_replace("'", "''", $target);
        DB::statement("VACUUM INTO '{$escaped}'");

        $keep = max(1, (int) $this->option('keep'));
        $backups = glob($directory.'/database-*.sqlite') ?: [];
        sort($backups);

        $obsolete = array_slice($backups, 0, max(0, count($backups) - $keep));

        foreach ($obsolete as $file) {
            @unlink($file);
        }

        $this->info("Backup created: {$target}");

        return self::SUCCESS;
    }
}

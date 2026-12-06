<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use PDO;

/**
 * A consistent copy of the shop's SQLite database, safe to take while the
 * shop is using the app (SQLite's VACUUM INTO). Keeps the newest copies and
 * removes older ones. Copy the backup folder somewhere else too (a synced
 * cloud folder or a USB stick): a backup on the same disk does not survive
 * the disk.
 */
#[Signature('shop:backup {--keep=30 : How many backups to keep}')]
#[Description('Back up the shop database to storage/app/backups')]
final class BackupDatabase extends Command
{
    public function handle(): int
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if (config("database.connections.{$connection}.driver") !== 'sqlite' || $database === ':memory:' || ! is_file($database)) {
            $this->error('Backups work on a SQLite database file. For MySQL or PostgreSQL, use the database\'s own backup tool.');

            return self::FAILURE;
        }

        $folder = storage_path('app/backups');
        File::ensureDirectoryExists($folder);

        $target = $folder.DIRECTORY_SEPARATOR.'shop-'.now()->format('Y-m-d-His').'.sqlite';

        $pdo = new PDO('sqlite:'.$database, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('VACUUM INTO '.$pdo->quote($target));

        $keep = max(1, (int) $this->option('keep'));
        $backups = collect(File::glob($folder.DIRECTORY_SEPARATOR.'shop-*.sqlite'))->sort()->values();

        foreach ($backups->slice(0, max(0, $backups->count() - $keep)) as $old) {
            File::delete($old);
        }

        $this->info('Backup saved: '.$target);

        return self::SUCCESS;
    }
}

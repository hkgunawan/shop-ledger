<?php

namespace App\Console\Commands;

use App\Support\BackupStatus;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Backs up the shop's SQLite database while the shop keeps working (SQLite's
 * VACUUM INTO), into storage/app/backups.
 *
 * The scheduler runs it every ten minutes. It makes a backup only when the
 * data changed since the newest backup and that backup is an hour old, so a
 * dead disk costs at most about an hour of work, and a closed shop makes no
 * backups at all. It keeps every backup from today and the newest one of
 * each earlier day, for the last --days days that have one.
 *
 * With BACKUP_COPY_TO set (a Google Drive folder or a USB stick), every
 * backup also goes there. A copy that could not be made, because the folder
 * was out of reach, is made on a later run. Each run writes status.json,
 * which the owner's dashboard reads to warn when backups stop.
 */
#[Signature('shop:backup
    {--now : Back up now, even if nothing changed or the last backup is recent}
    {--local : Only the backup on this computer; the copy folder catches up on the next run}
    {--days=30 : How many days of backups to keep}')]
#[Description('Back up the shop database to storage/app/backups (and to BACKUP_COPY_TO)')]
final class BackupDatabase extends Command
{
    /** At most one backup an hour, so a busy day doesn't fill the disk or the Google Drive upload. */
    public const MINUTES_BETWEEN = 60;

    /** Names this command makes and manages; any other file in the folders is left alone. */
    private const NAME = '/^shop-(\d{4}-\d{2}-\d{2})-\d{6}\.sqlite$/';

    public function handle(): int
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if (config("database.connections.{$connection}.driver") !== 'sqlite' || $database === ':memory:' || ! is_file($database)) {
            $this->error('Backups work on a SQLite database file. For MySQL or PostgreSQL, use the database\'s own backup tool.');

            return self::FAILURE;
        }

        $days = max(1, (int) $this->option('days'));
        $folder = BackupStatus::folder();
        File::ensureDirectoryExists($folder);

        $before = BackupStatus::read();
        $now = CarbonImmutable::now();
        $failed = false;
        $backupError = null;

        try {
            $made = $this->backUpIfDue($database, $folder, (bool) $this->option('now'));
            $this->info($made === null ? 'No backup needed: '.$this->whyNot($database, $folder) : 'Backup saved: '.$made);
        } catch (Throwable $e) {
            $backupError = $e->getMessage();
            $this->error('The backup failed: '.$backupError);
            $failed = true;
        }

        self::prune($folder, $days);
        $newest = self::backups($folder)->last();

        $copyFolder = trim((string) config('shop.backup.copy_to'));
        $sameFolder = $before->copyFolder === $copyFolder;
        $copyError = null;
        $copyAt = $sameFolder ? $before->copyAt : null;

        if ($copyFolder !== '' && (bool) $this->option('local')) {
            // The Windows scripts back up before an update or a restore, and a
            // Google Drive that is offline must not stop them. The next run
            // fills in the missing copies; until then, what was known about
            // the copy folder stays as it was.
            $copyError = $sameFolder ? $before->copyError : null;
            $this->info("The copies in {$copyFolder} wait for the next run.");
        } elseif ($copyFolder !== '') {
            try {
                $copied = $this->copyTo($copyFolder, $folder, $days);
                $copyAt = $now;
                $this->info($copied === 0 ? "The copies in {$copyFolder} are up to date." : "Copied {$copied} backup(s) to {$copyFolder}.");
            } catch (Throwable $e) {
                $copyError = $e->getMessage();
                $this->error('The copy failed: '.$copyError);
                $failed = true;
            }
        }

        (new BackupStatus(
            checkedAt: $now,
            backupAt: $newest === null ? null : self::modifiedAt($newest),
            backupFile: $newest === null ? null : basename($newest),
            backupError: $backupError,
            backupFailingSince: $backupError === null ? null : ($before->backupError !== null ? $before->backupFailingSince ?? $now : $now),
            copyFolder: $copyFolder === '' ? null : $copyFolder,
            copyAt: $copyFolder === '' ? null : $copyAt,
            copyError: $copyError,
            copyFailingSince: $copyError === null ? null : ($before->copyError !== null && $sameFolder ? $before->copyFailingSince ?? $now : $now),
        ))->save();

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** The path of the new backup, or null when none is needed yet. */
    private function backUpIfDue(string $database, string $folder, bool $force): ?string
    {
        if (! $force && $this->whyNot($database, $folder) !== null) {
            return null;
        }

        $startedAt = CarbonImmutable::now();
        $target = $folder.DIRECTORY_SEPARATOR.'shop-'.$startedAt->format('Y-m-d-His').'.sqlite';

        if (is_file($target)) {
            return $target;
        }

        // Written under another name first, checked, then renamed: a backup
        // cut off halfway (the PC switched off) never looks like a good one.
        $partial = $target.'.part';
        @unlink($partial);

        $source = new PDO('sqlite:'.$database, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $source->exec('VACUUM INTO '.$source->quote($partial));
        $source = null;

        $problem = self::problemIn($partial);

        if ($problem !== null) {
            @unlink($partial);

            throw new RuntimeException('The new backup failed its check: '.$problem);
        }

        if (! @rename($partial, $target)) {
            @unlink($partial);

            throw new RuntimeException('The new backup could not be renamed to '.basename($target).'.');
        }

        // The backup holds the data as it was when it started: work saved
        // while it ran counts as a change for the next run.
        @touch($target, $startedAt->getTimestamp());

        return $target;
    }

    /**
     * What is wrong with a database file (SQLite's quick_check), or null
     * when it is whole and readable. The restore script asks this too,
     * before it puts a backup back.
     */
    public static function problemIn(string $path): ?string
    {
        // SQLite would make an empty database where none is: check first.
        if (! is_file($path)) {
            return 'the file is missing';
        }

        try {
            $pdo = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $statement = $pdo->query('PRAGMA quick_check');
            $answer = $statement === false ? null : $statement->fetchColumn();
            $statement = null;
            $pdo = null;
        } catch (Throwable $e) {
            return $e->getMessage();
        }

        return $answer === 'ok' ? null : (is_string($answer) ? $answer : 'no answer');
    }

    /** Why no backup is needed now, or null when one is. */
    private function whyNot(string $database, string $folder): ?string
    {
        $newest = self::backups($folder)->last();

        if ($newest === null) {
            return null;
        }

        $backupAt = self::modifiedAt($newest);
        $changedAt = BackupStatus::databaseChangedAt($database);

        if ($changedAt === null || $changedAt->lt($backupAt)) {
            return 'nothing changed since the newest backup ('.basename($newest).').';
        }

        if ($backupAt->gt(CarbonImmutable::now()->subMinutes(self::MINUTES_BETWEEN))) {
            return 'the newest backup is less than '.self::MINUTES_BETWEEN.' minutes old ('.basename($newest).').';
        }

        return null;
    }

    /**
     * Copies the backups that the copy folder doesn't have yet, then thins it
     * out the same way. Only the last folder of the path is created: when
     * the drive itself is missing (Google Drive not running, USB stick out),
     * that is an error worth reporting, not a folder to make on C:.
     */
    private function copyTo(string $copyFolder, string $folder, int $days): int
    {
        $copyFolder = rtrim($copyFolder, '\\/');

        if (! is_dir($copyFolder)) {
            $parent = dirname($copyFolder);

            if ($parent === $copyFolder || ! is_dir($parent) || (! @mkdir($copyFolder) && ! is_dir($copyFolder))) {
                throw new RuntimeException("The folder {$copyFolder} can't be reached.");
            }
        }

        $copied = 0;

        foreach (self::backups($folder) as $backup) {
            $target = $copyFolder.DIRECTORY_SEPARATOR.basename($backup);

            if (is_file($target) && filesize($target) === filesize($backup)) {
                continue;
            }

            $partial = $target.'.part';

            if (! @copy($backup, $partial) || ! @rename($partial, $target)) {
                @unlink($partial);

                throw new RuntimeException('Could not copy '.basename($backup)." to {$copyFolder}.");
            }

            @touch($target, (int) filemtime($backup));
            $copied++;
        }

        self::prune($copyFolder, $days);

        return $copied;
    }

    /**
     * Keeps every backup from today and the newest of each earlier day, for
     * the newest $days days that have a backup (so a shop closed for two
     * weeks still keeps 30 days of work). Leftovers of a cut-off backup go too.
     */
    public static function prune(string $folder, int $days): void
    {
        $today = CarbonImmutable::now()->toDateString();
        $byDay = self::backups($folder)->groupBy(fn (string $path): string => self::dayOf($path));
        $keep = $byDay->keys()->sortDesc()->take($days);

        foreach ($byDay as $day => $paths) {
            $delete = ! $keep->contains($day) ? $paths : ($day === $today ? collect() : $paths->slice(0, -1));

            foreach ($delete as $path) {
                @unlink($path);
            }
        }

        foreach (File::glob($folder.DIRECTORY_SEPARATOR.'shop-*.sqlite.part') as $partial) {
            if ((int) @filemtime($partial) < CarbonImmutable::now()->subHour()->getTimestamp()) {
                @unlink($partial);
            }
        }
    }

    /**
     * The backups in a folder, oldest first (the names sort by time).
     *
     * @return Collection<int, string>
     */
    public static function backups(string $folder): Collection
    {
        return collect(File::glob($folder.DIRECTORY_SEPARATOR.'shop-*.sqlite'))
            ->filter(fn (string $path): bool => preg_match(self::NAME, basename($path)) === 1)
            ->sort()
            ->values();
    }

    private static function dayOf(string $path): string
    {
        preg_match(self::NAME, basename($path), $match);

        return $match[1] ?? '';
    }

    private static function modifiedAt(string $path): CarbonImmutable
    {
        clearstatcache(true, $path);

        return CarbonImmutable::createFromTimestamp((int) filemtime($path), (string) config('app.timezone'));
    }
}

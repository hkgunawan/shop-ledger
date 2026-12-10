<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * What the last backup run saw, kept in storage/app/backups/status.json by
 * `php artisan shop:backup`, and the warnings the owner gets when backups
 * stop. A safe fallback hides problems: the backups stay on disk when the
 * scheduler dies or Google Drive signs out, so something has to say how old
 * they are.
 *
 * Reading the status only touches this small local file and the database
 * file's time, never the copy folder, which can be a slow Google Drive.
 */
final readonly class BackupStatus
{
    /** The scheduler checks every 10 minutes; this long without a check means it stopped. */
    public const STALE_MINUTES = 30;

    /** A backup that keeps failing this long is reported (one failure can be a locked file). */
    public const BACKUP_GRACE_MINUTES = 30;

    /** The copy folder may be out of reach this long (Google Drive offline for a while). */
    public const COPY_GRACE_HOURS = 2;

    public function __construct(
        public ?CarbonImmutable $checkedAt = null,
        public ?CarbonImmutable $backupAt = null,
        public ?string $backupFile = null,
        public ?string $backupError = null,
        public ?CarbonImmutable $backupFailingSince = null,
        public ?string $copyFolder = null,
        public ?CarbonImmutable $copyAt = null,
        public ?string $copyError = null,
        public ?CarbonImmutable $copyFailingSince = null,
    ) {}

    public static function folder(): string
    {
        return storage_path('app'.DIRECTORY_SEPARATOR.'backups');
    }

    public static function path(): string
    {
        return self::folder().DIRECTORY_SEPARATOR.'status.json';
    }

    /**
     * On for a real shop (production), off in the demo and in development,
     * where no scheduler runs backups.
     */
    public static function monitored(): bool
    {
        return config('shop.backup.monitor') === true && ! Demo::enabled();
    }

    /** The status as the last run left it; never run, unreadable or broken counts as never run. */
    public static function read(): self
    {
        $json = is_file(self::path()) ? @file_get_contents(self::path()) : false;
        $data = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($data)) {
            return new self;
        }

        $text = fn (string $key): ?string => isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '' ? $data[$key] : null;
        $time = function (string $key) use ($text): ?CarbonImmutable {
            $value = $text($key);

            try {
                return $value === null ? null : CarbonImmutable::parse($value);
            } catch (Throwable) {
                return null;
            }
        };

        return new self(
            checkedAt: $time('checked_at'),
            backupAt: $time('backup_at'),
            backupFile: $text('backup_file'),
            backupError: $text('backup_error'),
            backupFailingSince: $time('backup_failing_since'),
            copyFolder: $text('copy_folder'),
            copyAt: $time('copy_at'),
            copyError: $text('copy_error'),
            copyFailingSince: $time('copy_failing_since'),
        );
    }

    public function save(): void
    {
        File::ensureDirectoryExists(self::folder());

        $json = json_encode([
            'checked_at' => $this->checkedAt?->toIso8601String(),
            'backup_at' => $this->backupAt?->toIso8601String(),
            'backup_file' => $this->backupFile,
            'backup_error' => $this->backupError,
            'backup_failing_since' => $this->backupFailingSince?->toIso8601String(),
            'copy_folder' => $this->copyFolder,
            'copy_at' => $this->copyAt?->toIso8601String(),
            'copy_error' => $this->copyError,
            'copy_failing_since' => $this->copyFailingSince?->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        // Written next to it and renamed, so the dashboard never reads half a
        // file. Windows refuses the rename while someone reads the old file:
        // then it is written in place, which is still a whole file a moment later.
        $temporary = self::path().'.tmp';
        File::put($temporary, $json);

        if (! @rename($temporary, self::path())) {
            File::put(self::path(), $json);
            @unlink($temporary);
        }
    }

    /**
     * When the shop's data last changed: the SQLite file or its write-ahead
     * log, whichever is newer. Null without a SQLite database file.
     */
    public static function databaseChangedAt(?string $database = null): ?CarbonImmutable
    {
        $connection = config('database.default');
        $database ??= (string) config("database.connections.{$connection}.database");

        if (config("database.connections.{$connection}.driver") !== 'sqlite' || ! is_file($database)) {
            return null;
        }

        clearstatcache();
        $times = array_filter([@filemtime($database), @filemtime($database.'-wal')], is_int(...));

        return $times === [] ? null : CarbonImmutable::createFromTimestamp(max($times), (string) config('app.timezone'));
    }

    /**
     * What the owner should know, in plain words, or nothing when backups
     * work.
     *
     * @return list<string>
     */
    public function problems(?CarbonImmutable $databaseChangedAt = null): array
    {
        $now = CarbonImmutable::now();
        $problems = [];
        $ask = __('Restart the computer. If this message stays, ask whoever set up Shop Ledger.');

        if ($this->checkedAt === null) {
            $problems[] = __('Backups have not run on this computer yet.').' '.$ask;
        } elseif ($this->checkedAt->lt($now->subMinutes(self::STALE_MINUTES))) {
            $problems[] = __('Backups stopped: the last check was :time.', ['time' => self::when($this->checkedAt)]).' '.$ask;
        }

        if ($this->backupError !== null && $this->backupFailingSince !== null && $this->backupFailingSince->lte($now->subMinutes(self::BACKUP_GRACE_MINUTES))) {
            $problems[] = __('Backups have been failing since :time: :error', ['time' => self::when($this->backupFailingSince), 'error' => $this->backupError]);
        }

        if ($this->copyFolder !== null && $this->copyError !== null && $this->copyFailingSince !== null && $this->copyFailingSince->lte($now->subHours(self::COPY_GRACE_HOURS))) {
            $problems[] = __('Backups have not reached :folder since :time. Is Google Drive running, or the USB stick plugged in?', ['folder' => $this->copyFolder, 'time' => self::when($this->copyFailingSince)]);
        }

        if ($this->backupAt !== null && $databaseChangedAt !== null && $this->backupAt->lt($now->subDay()) && $databaseChangedAt->gt($this->backupAt)) {
            $problems[] = __('The newest backup is from :time, and the work since then is not in a backup yet.', ['time' => self::when($this->backupAt)]);
        }

        return $problems;
    }

    /** "14:20" today, "9 Dec 14:20" on another day. */
    public static function when(CarbonImmutable $time): string
    {
        $time = $time->setTimezone((string) config('app.timezone'));

        return $time->isToday() ? $time->format('H:i') : $time->translatedFormat('j M H:i');
    }
}

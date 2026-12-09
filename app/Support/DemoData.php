<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * The public demo's data. It is saved once when the demo image is built
 * (snapshot), moved forward so its newest sale is today, and put back every
 * few minutes, so nothing a visitor types (rude product names included) stays
 * for the next visitor for long.
 *
 * SQLite only, and only while Demo::enabled(), which needs a database made by
 * DemoSeeder: none of this can ever touch a real shop's data.
 */
final class DemoData
{
    /** Tables a reset leaves alone: visitors stay signed in, and the cache keeps the reset time. */
    private const KEEP = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    /** The SQLite function that adds days to each kind of date column. */
    private const SHIFT_FUNCTIONS = [
        'date' => 'date',
        'datetime' => 'datetime',
        'timestamp' => 'datetime',
    ];

    private const RESET_AT = 'demo.reset_at';

    /**
     * Saves the demo data as it is now, for later resets.
     */
    public function snapshot(): string
    {
        $this->ensureDemo();

        $path = (string) config('demo.snapshot');
        File::delete($path);
        DB::statement('vacuum into '.DB::getPdo()->quote($path));

        return $path;
    }

    /**
     * Moves every date in every demo table forward by the same number of
     * days, so the newest sale is today and due dates keep their distance.
     *
     * @return int the days moved (0 when the data is already up to date)
     */
    public function moveToToday(): int
    {
        $this->ensureDemo();

        $newest = DB::table('sales')->max('occurred_on');

        if (! is_string($newest)) {
            return 0;
        }

        $days = (int) CarbonImmutable::parse($newest)->startOfDay()->diffInDays(CarbonImmutable::today(), false);

        if ($days <= 0) {
            return 0;
        }

        DB::transaction(function () use ($days): void {
            $grammar = DB::getQueryGrammar();

            foreach ($this->tables() as $table) {
                foreach (Schema::getColumns($table) as $column) {
                    $function = self::SHIFT_FUNCTIONS[$column['type_name']] ?? null;

                    if ($function === null) {
                        continue;
                    }

                    $name = $grammar->wrap($column['name']);

                    DB::update(
                        "update {$grammar->wrapTable($table)} set {$name} = {$function}({$name}, ?) where {$name} is not null",
                        ["+{$days} days"],
                    );
                }
            }
        });

        return $days;
    }

    /**
     * Puts every demo table back as the snapshot has it, then moves it to today.
     *
     * @return int the days moved after putting it back
     */
    public function reset(): int
    {
        $this->ensureDemo();

        $snapshot = (string) config('demo.snapshot');

        if (! is_file($snapshot)) {
            throw new RuntimeException("There is no demo snapshot at {$snapshot}. Run php artisan demo:snapshot first.");
        }

        $tables = $this->tables();
        $grammar = DB::getQueryGrammar();
        $placeholders = implode(', ', array_fill(0, count($tables), '?'));
        // Columns by name, not by position, so the copy can never shift a value into the wrong column.
        $columns = array_map(
            fn (string $table): string => implode(', ', array_map($grammar->wrap(...), Schema::getColumnListing($table))),
            array_combine($tables, $tables),
        );

        // ATTACH, and switching foreign keys off, only work outside a transaction.
        // Keys must be off: the schema refuses deletes (ON DELETE RESTRICT), and
        // SQLite checks that at once, not at the end of the transaction.
        DB::statement('attach database ? as snapshot', [$snapshot]);

        try {
            Schema::withoutForeignKeyConstraints(function () use ($tables, $grammar, $placeholders, $columns): void {
                DB::transaction(function () use ($tables, $grammar, $placeholders, $columns): void {
                    foreach ($tables as $table) {
                        $wrapped = $grammar->wrapTable($table);
                        DB::delete("delete from {$wrapped}");
                        DB::insert("insert into {$wrapped} ({$columns[$table]}) select {$columns[$table]} from snapshot.{$wrapped}");
                    }

                    // New ids carry on from the seeded ones, so sale numbers start again where the demo began.
                    DB::delete("delete from sqlite_sequence where name in ({$placeholders})", $tables);
                    DB::insert("insert into sqlite_sequence select * from snapshot.sqlite_sequence where name in ({$placeholders})", $tables);
                });
            });
        } finally {
            DB::statement('detach database snapshot');
        }

        return $this->moveToToday();
    }

    /**
     * Called on every demo request. Puts the demo back once reset_every
     * minutes have passed since the last reset, or since the first visit
     * after the demo started. Without a snapshot there is nothing to go back to.
     */
    public function resetIfDue(): bool
    {
        $minutes = Demo::resetMinutes();

        if ($minutes === null) {
            return false;
        }

        $last = Cache::get(self::RESET_AT);

        if (! is_int($last)) {
            Cache::forever(self::RESET_AT, now()->getTimestamp());

            return false;
        }

        if (! $this->isDue($last, $minutes)) {
            return false;
        }

        // Two visits at once: one resets, the other carries on.
        return (bool) Cache::lock('demo.reset', 120)->get(function () use ($minutes): bool {
            if (! $this->isDue((int) Cache::get(self::RESET_AT, 0), $minutes)) {
                return false;
            }

            // A reset that fails must not take the demo down with it: it is
            // logged, the visit carries on, and the next try is a period later.
            try {
                $this->reset();
                $done = true;
            } catch (Throwable $e) {
                report($e);
                $done = false;
            }

            Cache::forever(self::RESET_AT, now()->getTimestamp());

            return $done;
        });
    }

    private function isDue(int $last, int $minutes): bool
    {
        return now()->getTimestamp() - $last >= $minutes * 60;
    }

    private function ensureDemo(): void
    {
        if (! Demo::enabled()) {
            throw new RuntimeException('Demo data only changes with DEMO_MODE=true, on a database made by DemoSeeder.');
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('The demo runs on SQLite.');
        }
    }

    /**
     * The demo's own tables in the main database.
     *
     * @return list<string>
     */
    private function tables(): array
    {
        $tables = [];

        foreach (Schema::getTables() as $table) {
            $name = $table['name'];

            if (($table['schema'] ?? 'main') !== 'main' || in_array($name, self::KEEP, true) || str_starts_with($name, 'sqlite_')) {
                continue;
            }

            $tables[] = $name;
        }

        return $tables;
    }
}

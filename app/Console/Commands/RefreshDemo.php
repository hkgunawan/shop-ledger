<?php

namespace App\Console\Commands;

use App\Support\Demo;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves the demo data forward so its newest sale is today. The demo image is
 * seeded when it is built, and a demo can start weeks later: without this,
 * "Sales today" would be empty and every debt late. Every date column in
 * every table moves by the same number of days, so due dates, reports and the
 * cash book keep their shape.
 */
#[Signature('demo:refresh')]
#[Description('Move the demo data forward so its newest sale is today (demo mode only)')]
final class RefreshDemo extends Command
{
    /** The SQLite function that adds days to each kind of date column. */
    private const SHIFT_FUNCTIONS = [
        'date' => 'date',
        'datetime' => 'datetime',
        'timestamp' => 'datetime',
    ];

    public function handle(): int
    {
        if (! Demo::enabled()) {
            $this->error('This rewrites every date in the database, so it only runs with DEMO_MODE=true.');

            return self::FAILURE;
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->error('The demo runs on SQLite.');

            return self::FAILURE;
        }

        $newest = DB::table('sales')->max('occurred_on');

        if (! is_string($newest)) {
            $this->info('No sales yet, so there is nothing to move.');

            return self::SUCCESS;
        }

        $days = (int) CarbonImmutable::parse($newest)->startOfDay()->diffInDays(CarbonImmutable::today(), false);

        if ($days <= 0) {
            $this->info('The demo data is already up to date.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($days): void {
            $grammar = DB::getQueryGrammar();

            foreach (Schema::getTables() as $table) {
                foreach (Schema::getColumns($table['name']) as $column) {
                    $function = self::SHIFT_FUNCTIONS[$column['type_name']] ?? null;

                    if ($function === null) {
                        continue;
                    }

                    $name = $grammar->wrap($column['name']);

                    DB::update(
                        "update {$grammar->wrapTable($table['name'])} set {$name} = {$function}({$name}, ?) where {$name} is not null",
                        ["+{$days} days"],
                    );
                }
            }
        });

        $this->info("Moved the demo data forward by {$days} days.");

        return self::SUCCESS;
    }
}

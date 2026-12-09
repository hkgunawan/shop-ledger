<?php

namespace App\Console\Commands;

use App\Support\DemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Moves the demo data forward so its newest sale is today. The demo image is
 * seeded when it is built, and a demo can start weeks later: without this,
 * "Sales today" would be empty and every debt late. Every date column in
 * every demo table moves by the same number of days, so due dates, reports
 * and the cash book keep their shape.
 */
#[Signature('demo:refresh')]
#[Description('Move the demo data forward so its newest sale is today (demo mode only)')]
final class RefreshDemo extends Command
{
    public function handle(DemoData $demo): int
    {
        try {
            $days = $demo->moveToToday();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($days === 0 ? 'The demo data is already up to date.' : "Moved the demo data forward by {$days} days.");

        return self::SUCCESS;
    }
}

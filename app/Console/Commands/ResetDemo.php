<?php

namespace App\Console\Commands;

use App\Support\DemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Puts the demo back to its snapshot and moves it to today. The demo does
 * this by itself every few minutes (DemoGuard); this command does it now.
 */
#[Signature('demo:reset')]
#[Description('Put the demo data back to its snapshot and move it to today (demo mode only)')]
final class ResetDemo extends Command
{
    public function handle(DemoData $demo): int
    {
        try {
            $days = $demo->reset();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($days === 0 ? 'The demo data is back to its snapshot.' : "The demo data is back to its snapshot, moved forward by {$days} days.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Support\DemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Saves the freshly seeded demo data, so the demo can go back to it every
 * few minutes. Run once, when the demo image is built (see the Dockerfile).
 */
#[Signature('demo:snapshot')]
#[Description('Save the demo data as it is now, for the demo resets (demo mode only)')]
final class SnapshotDemo extends Command
{
    public function handle(DemoData $demo): int
    {
        try {
            $path = $demo->snapshot();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Saved the demo data to {$path}.");

        return self::SUCCESS;
    }
}

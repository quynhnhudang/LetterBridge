<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Reading deletes its workspace in a `finally` block, but a worker that is
 * killed (out of memory, a crash, a restart) never reaches it. This removes
 * workspaces old enough that no reading job can still be using them: the
 * job timeout is 5 minutes, so an hour leaves a wide margin.
 */
#[Signature('reading:prune-workspaces {--minutes=60 : Remove workspaces older than this}')]
#[Description('Delete reading workspaces left behind by a stopped worker')]
final class PruneReadingWorkspaces extends Command
{
    public function handle(): int
    {
        $root = config()->string('letterbridge.reading.workspace_path');
        $cutoff = time() - 60 * (int) $this->option('minutes');
        $removed = 0;

        foreach (File::isDirectory($root) ? File::directories($root) : [] as $directory) {
            if (File::lastModified($directory) < $cutoff) {
                File::deleteDirectory($directory);
                $removed++;
            }
        }

        $this->info("Removed {$removed} old reading workspace(s).");

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Reading;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/**
 * Runs a command-line tool and returns what it printed.
 *
 * The command is always an argument array, so no shell is involved and a
 * file path can never be read as extra options or commands. Every run has a
 * time limit. Failures throw ToolFailed, which never carries the tool's output.
 */
final class ToolRunner
{
    /**
     * @param  list<string>  $command
     *
     * @throws ToolFailed
     */
    public function run(array $command, int $timeoutSeconds): string
    {
        $tool = basename($command[0]);

        try {
            $result = Process::timeout($timeoutSeconds)->run($command);
        } catch (ProcessTimedOutException) {
            throw ToolFailed::timedOut($tool, $timeoutSeconds);
        }

        if ($result->failed()) {
            throw ToolFailed::exited($tool, $result->exitCode());
        }

        return $result->output();
    }
}

<?php

declare(strict_types=1);

namespace App\Reading;

use Closure;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A private folder for the plaintext files the reading tools need: the
 * decrypted document and its page images. The folder is mode 0700 and the
 * decrypted file 0600, and the whole folder is deleted when the work ends,
 * whether it succeeded or failed. Folders left behind by a killed worker are
 * removed by the reading:prune-workspaces command.
 */
final readonly class Workspace
{
    private function __construct(public string $directory) {}

    /**
     * @template TResult
     *
     * @param  Closure(self): TResult  $work
     * @return TResult
     */
    public static function use(string $root, Closure $work): mixed
    {
        $directory = rtrim($root, '/').'/'.Str::uuid7();

        if (! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('The reading workspace could not be created.');
        }

        // mkdir() applies the process umask; make sure no one else can look inside.
        chmod($directory, 0700);

        try {
            return $work(new self($directory));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function path(string $name): string
    {
        return $this->directory.'/'.$name;
    }

    /**
     * Writes decrypted chunks to a new file that only this process's user can read.
     *
     * @param  iterable<string>  $chunks
     */
    public function write(string $name, iterable $chunks): string
    {
        $path = $this->path($name);
        $handle = fopen($path, 'xb');

        if ($handle === false) {
            throw new RuntimeException('The reading workspace could not write a file.');
        }

        try {
            // Restrict the file before any plaintext goes into it.
            chmod($path, 0600);

            foreach ($chunks as $chunk) {
                fwrite($handle, $chunk);
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }
}

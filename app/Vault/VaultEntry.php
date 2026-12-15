<?php

declare(strict_types=1);

namespace App\Vault;

/**
 * What the vault hands back after encrypting a file: where the ciphertext is
 * (relative to the vault directory) and the file's key, wrapped by the master key.
 */
final readonly class VaultEntry
{
    public function __construct(
        public string $path,
        public string $wrappedKey,
    ) {}
}

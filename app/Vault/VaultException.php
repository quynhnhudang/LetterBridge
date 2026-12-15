<?php

declare(strict_types=1);

namespace App\Vault;

use RuntimeException;

class VaultException extends RuntimeException
{
    public static function invalidMasterKey(): self
    {
        return new self('LETTERBRIDGE_VAULT_KEY must be a base64-encoded 32-byte key. Generate one with `php artisan vault:generate-key`.');
    }

    public static function cannotWrite(string $path): self
    {
        return new self("The vault could not write {$path}.");
    }
}

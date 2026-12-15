<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Prints a new master key. It deliberately does not write to .env: the person
 * running it decides where the key lives (.env locally, a secret store in production).
 */
#[Signature('vault:generate-key')]
#[Description('Print a new random LETTERBRIDGE_VAULT_KEY')]
final class GenerateVaultKey extends Command
{
    public function handle(): int
    {
        $this->line('LETTERBRIDGE_VAULT_KEY='.base64_encode(random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES)));
        $this->newLine();
        $this->warn('Store this key safely. Files encrypted with it cannot be read without it, and changing it makes existing files unreadable.');

        return self::SUCCESS;
    }
}

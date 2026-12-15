<?php

declare(strict_types=1);

namespace App\Vault;

use Generator;

/**
 * Stores document files encrypted at rest. Callers never see keys: they get
 * back a VaultEntry to save on the document row, and hand it back to read.
 *
 * The document ID is bound into the encryption, so an entry only decrypts
 * for the document it was created for.
 */
interface DocumentVault
{
    /**
     * @throws VaultException
     */
    public function encrypt(string $plaintextPath, string $documentId): VaultEntry;

    /**
     * Checks the key and file header immediately, then returns a generator
     * that yields the plaintext in chunks, so large files never sit in memory
     * whole. A chunk that was changed, or a file that was cut short, makes the
     * generator throw when it reaches that point.
     *
     * @return Generator<int, string>
     *
     * @throws DecryptionFailed if the key was changed or swapped, or the file is damaged
     */
    public function decrypt(VaultEntry $entry, string $documentId): Generator;

    public function delete(VaultEntry $entry): void;
}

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

    /**
     * Encrypts text taken from the document (a page's text, or later an
     * extracted value) with the document's own file key. The purpose names
     * what the text is, such as "page:1", and is bound into the encryption
     * together with the document ID, so the result only decrypts for that
     * document and that purpose.
     *
     * @throws DecryptionFailed if the document's file key cannot be unwrapped
     */
    public function encryptText(VaultEntry $entry, string $documentId, string $purpose, string $text): string;

    /**
     * @throws DecryptionFailed if the key, document, purpose or ciphertext does not match
     */
    public function decryptText(VaultEntry $entry, string $documentId, string $purpose, string $ciphertext): string;
}

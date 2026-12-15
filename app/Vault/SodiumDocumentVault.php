<?php

declare(strict_types=1);

namespace App\Vault;

use Generator;
use SensitiveParameter;
use Throwable;

/**
 * Envelope encryption with libsodium (see docs/adr/0002-vault-file-format-and-key-wrapping.md).
 *
 * 1. Every file gets its own random key.
 * 2. The file is encrypted with that key using secretstream
 *    (XChaCha20-Poly1305), in 64 KB chunks, so large files are never held in
 *    memory and every chunk is authenticated.
 * 3. The file key is encrypted ("wrapped") with the master key from
 *    LETTERBRIDGE_VAULT_KEY. The document ID is the associated data, so a
 *    wrapped key copied onto another document's row will not unwrap.
 *
 * Vault file layout: [1 byte format version][24 byte stream header][chunks...]
 * Wrapped key layout: "v1:" + base64(24 byte nonce + encrypted file key)
 *
 * Text taken from a document (page text, extracted values) is encrypted with
 * the same file key, see docs/adr/0005-encrypt-extracted-text-with-the-file-key.md:
 * Encrypted text layout: "t1:" + base64(24 byte nonce + ciphertext)
 *
 * This class uses only PHP and sodium, so it can be unit-tested without Laravel.
 */
final readonly class SodiumDocumentVault implements DocumentVault
{
    private const string FORMAT_VERSION = "\x01";

    private const string KEY_PREFIX = 'v1:';

    private const string TEXT_PREFIX = 't1:';

    private const int CHUNK_BYTES = 65_536;

    public function __construct(
        #[SensitiveParameter] private string $masterKey,
        private string $directory,
    ) {
        if (strlen($masterKey) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw VaultException::invalidMasterKey();
        }
    }

    public static function fromBase64(#[SensitiveParameter] ?string $encodedKey, string $directory): self
    {
        $key = base64_decode((string) $encodedKey, strict: true);

        if ($key === false) {
            throw VaultException::invalidMasterKey();
        }

        return new self($key, $directory);
    }

    public function encrypt(string $plaintextPath, string $documentId): VaultEntry
    {
        $relativePath = $documentId.'.bin';
        $target = $this->absolutePath($relativePath);
        $this->ensureDirectoryExists();

        // Never overwrite: two documents can never share a file. The "x" mode
        // below also refuses, in case another process creates the file first.
        if (file_exists($target)) {
            throw VaultException::cannotWrite($relativePath);
        }

        $input = fopen($plaintextPath, 'rb');

        if ($input === false) {
            throw VaultException::cannotWrite($relativePath);
        }

        $output = fopen($target, 'xb');

        if ($output === false) {
            fclose($input);

            throw VaultException::cannotWrite($relativePath);
        }

        $fileKey = sodium_crypto_secretstream_xchacha20poly1305_keygen();

        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($fileKey);
            fwrite($output, self::FORMAT_VERSION.$header);

            // The chunk that reaches end-of-file is tagged FINAL. When decrypting,
            // a missing FINAL tag means the file was cut short.
            do {
                $chunk = (string) fread($input, self::CHUNK_BYTES);
                $tag = feof($input)
                    ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;

                fwrite($output, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag));
            } while (! feof($input));

            $wrappedKey = $this->wrap($fileKey, $documentId);
        } catch (Throwable $e) {
            fclose($output);
            unlink($target);

            throw $e;
        } finally {
            sodium_memzero($fileKey);
            fclose($input);
        }

        fclose($output);
        chmod($target, 0600);

        return new VaultEntry($relativePath, $wrappedKey);
    }

    public function decrypt(VaultEntry $entry, string $documentId): Generator
    {
        // Everything that can fail before the first byte happens here, eagerly,
        // so a wrong key or a damaged header is reported before a download starts.
        $fileKey = $this->unwrap($entry->wrappedKey, $documentId);
        $input = fopen($this->absolutePath($entry->path), 'rb');

        if ($input === false) {
            sodium_memzero($fileKey);

            throw DecryptionFailed::content();
        }

        try {
            if (fread($input, 1) !== self::FORMAT_VERSION) {
                throw DecryptionFailed::content();
            }

            $header = (string) fread($input, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

            if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw DecryptionFailed::truncated();
            }

            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $fileKey);
        } catch (Throwable $e) {
            fclose($input);

            throw $e;
        } finally {
            sodium_memzero($fileKey);
        }

        return $this->decryptChunks($input, $state);
    }

    /**
     * @param  resource  $input
     * @return Generator<int, string>
     */
    private function decryptChunks($input, string $state): Generator
    {
        try {
            $finished = false;

            while (($ciphertext = (string) fread($input, self::CHUNK_BYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)) !== '') {
                // Data after the FINAL chunk means someone appended to the file.
                if ($finished) {
                    throw DecryptionFailed::content();
                }

                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $ciphertext);

                if ($result === false) {
                    throw DecryptionFailed::content();
                }

                [$plaintext, $tag] = $result;
                $finished = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;

                yield $plaintext;
            }

            if (! $finished) {
                throw DecryptionFailed::truncated();
            }
        } finally {
            fclose($input);
        }
    }

    public function delete(VaultEntry $entry): void
    {
        $path = $this->absolutePath($entry->path);

        if (is_file($path)) {
            unlink($path);
        }
    }

    public function encryptText(VaultEntry $entry, string $documentId, string $purpose, #[SensitiveParameter] string $text): string
    {
        $fileKey = $this->unwrap($entry->wrappedKey, $documentId);

        try {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
                $text,
                $this->textAssociatedData($documentId, $purpose),
                $nonce,
                $fileKey,
            );
        } finally {
            sodium_memzero($fileKey);
        }

        return self::TEXT_PREFIX.base64_encode($nonce.$ciphertext);
    }

    public function decryptText(VaultEntry $entry, string $documentId, string $purpose, string $ciphertext): string
    {
        if (! str_starts_with($ciphertext, self::TEXT_PREFIX)) {
            throw DecryptionFailed::text();
        }

        $decoded = base64_decode(substr($ciphertext, strlen(self::TEXT_PREFIX)), strict: true);

        if ($decoded === false || strlen($decoded) < SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) {
            throw DecryptionFailed::text();
        }

        $fileKey = $this->unwrap($entry->wrappedKey, $documentId);

        try {
            $text = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                substr($decoded, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
                $this->textAssociatedData($documentId, $purpose),
                substr($decoded, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
                $fileKey,
            );
        } finally {
            sodium_memzero($fileKey);
        }

        if ($text === false) {
            throw DecryptionFailed::text();
        }

        return $text;
    }

    private function wrap(#[SensitiveParameter] string $fileKey, string $documentId): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $fileKey,
            $this->associatedData($documentId),
            $nonce,
            $this->masterKey,
        );

        return self::KEY_PREFIX.base64_encode($nonce.$ciphertext);
    }

    private function unwrap(string $wrappedKey, string $documentId): string
    {
        if (! str_starts_with($wrappedKey, self::KEY_PREFIX)) {
            throw DecryptionFailed::wrappedKey();
        }

        $decoded = base64_decode(substr($wrappedKey, strlen(self::KEY_PREFIX)), strict: true);

        if ($decoded === false || strlen($decoded) <= SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            throw DecryptionFailed::wrappedKey();
        }

        $fileKey = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($decoded, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
            $this->associatedData($documentId),
            substr($decoded, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
            $this->masterKey,
        );

        if ($fileKey === false) {
            throw DecryptionFailed::wrappedKey();
        }

        return $fileKey;
    }

    private function associatedData(string $documentId): string
    {
        return 'letterbridge-document:'.$documentId;
    }

    /**
     * A document ID is a UUID, which never contains ":", so the document ID
     * and purpose cannot run into each other.
     */
    private function textAssociatedData(string $documentId, string $purpose): string
    {
        return 'letterbridge-text:'.$documentId.':'.$purpose;
    }

    private function absolutePath(string $relativePath): string
    {
        return rtrim($this->directory, '/').'/'.$relativePath;
    }

    private function ensureDirectoryExists(): void
    {
        if (! is_dir($this->directory) && ! mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            throw VaultException::cannotWrite($this->directory);
        }
    }
}

<?php

declare(strict_types=1);

use App\Vault\DecryptionFailed;
use App\Vault\SodiumDocumentVault;
use App\Vault\VaultEntry;
use App\Vault\VaultException;

const DOCUMENT_ID = '0193f1c2-0000-7000-8000-000000000001';
const OTHER_DOCUMENT_ID = '0193f1c2-0000-7000-8000-000000000002';

beforeEach(function (): void {
    $this->directory = sys_get_temp_dir().'/vault-test-'.bin2hex(random_bytes(6));
    $this->vault = new SodiumDocumentVault(random_bytes(32), $this->directory);
});

afterEach(function (): void {
    foreach (glob($this->directory.'/*') ?: [] as $file) {
        unlink($file);
    }

    if (is_dir($this->directory)) {
        rmdir($this->directory);
    }
});

function plaintextFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'plain-');
    file_put_contents($path, $contents);

    return $path;
}

function readAll(Generator $chunks): string
{
    return implode('', iterator_to_array($chunks, false));
}

function vaultFile(object $test, VaultEntry $entry): string
{
    return $test->directory.'/'.$entry->path;
}

it('decrypts exactly what it encrypted', function (int $size): void {
    $plaintext = $size === 0 ? '' : random_bytes($size);

    $entry = $this->vault->encrypt(plaintextFile($plaintext), DOCUMENT_ID);

    expect(readAll($this->vault->decrypt($entry, DOCUMENT_ID)))->toBe($plaintext);
})->with([
    'empty file' => 0,
    'small file' => 100,
    'exactly one chunk' => 65_536,
    'several chunks' => 65_536 * 3 + 7,
]);

it('stores ciphertext that does not contain the plaintext', function (): void {
    $plaintext = str_repeat('Account number 0000-TEST-0000. ', 500);

    $entry = $this->vault->encrypt(plaintextFile($plaintext), DOCUMENT_ID);
    $stored = file_get_contents(vaultFile($this, $entry));

    expect($stored)->not->toContain('Account number')
        ->and(strlen((string) $stored))->toBeGreaterThan(strlen($plaintext));
});

it('gives every file its own key', function (): void {
    $path = plaintextFile('same content');

    $first = $this->vault->encrypt($path, DOCUMENT_ID);
    $second = $this->vault->encrypt($path, OTHER_DOCUMENT_ID);

    expect($first->wrappedKey)->not->toBe($second->wrappedKey)
        ->and(file_get_contents(vaultFile($this, $first)))->not->toBe(file_get_contents(vaultFile($this, $second)));
});

it('writes a versioned wrapped key', function (): void {
    $entry = $this->vault->encrypt(plaintextFile('x'), DOCUMENT_ID);

    expect($entry->wrappedKey)->toStartWith('v1:')
        ->and($entry->path)->toBe(DOCUMENT_ID.'.bin');
});

it('refuses to overwrite an existing vault file', function (): void {
    $this->vault->encrypt(plaintextFile('first'), DOCUMENT_ID);

    expect(fn () => $this->vault->encrypt(plaintextFile('second'), DOCUMENT_ID))
        ->toThrow(VaultException::class);
});

describe('tampering', function (): void {
    it('detects a changed byte in the encrypted content', function (): void {
        $entry = $this->vault->encrypt(plaintextFile(random_bytes(1000)), DOCUMENT_ID);
        $path = vaultFile($this, $entry);
        $bytes = (string) file_get_contents($path);
        $bytes[500] = $bytes[500] ^ "\x01";
        file_put_contents($path, $bytes);

        readAll($this->vault->decrypt($entry, DOCUMENT_ID));
    })->throws(DecryptionFailed::class);

    it('detects a changed byte in the stream header', function (): void {
        $entry = $this->vault->encrypt(plaintextFile('hello'), DOCUMENT_ID);
        $path = vaultFile($this, $entry);
        $bytes = (string) file_get_contents($path);
        $bytes[5] = $bytes[5] ^ "\x01";
        file_put_contents($path, $bytes);

        readAll($this->vault->decrypt($entry, DOCUMENT_ID));
    })->throws(DecryptionFailed::class);

    it('detects a file that was cut short at a chunk boundary', function (): void {
        $entry = $this->vault->encrypt(plaintextFile(random_bytes(65_536 * 2 + 10)), DOCUMENT_ID);
        $path = vaultFile($this, $entry);
        $bytes = (string) file_get_contents($path);
        // Keep the version byte, header and the first two full chunks; drop the final chunk.
        file_put_contents($path, substr($bytes, 0, 1 + 24 + 2 * (65_536 + 17)));

        readAll($this->vault->decrypt($entry, DOCUMENT_ID));
    })->throws(DecryptionFailed::class, 'cut short');

    it('detects data appended after the final chunk', function (): void {
        $entry = $this->vault->encrypt(plaintextFile('hello'), DOCUMENT_ID);
        file_put_contents(vaultFile($this, $entry), 'extra bytes', FILE_APPEND);

        readAll($this->vault->decrypt($entry, DOCUMENT_ID));
    })->throws(DecryptionFailed::class);

    it('detects a changed wrapped key before reading the file', function (): void {
        $entry = $this->vault->encrypt(plaintextFile('hello'), DOCUMENT_ID);
        $changed = new VaultEntry($entry->path, substr($entry->wrappedKey, 0, -4).'AAA=');

        $this->vault->decrypt($changed, DOCUMENT_ID);
    })->throws(DecryptionFailed::class, 'unwrapped');
});

describe('keys', function (): void {
    it('cannot be decrypted with a different master key', function (): void {
        $entry = $this->vault->encrypt(plaintextFile('hello'), DOCUMENT_ID);
        $otherVault = new SodiumDocumentVault(random_bytes(32), $this->directory);

        $otherVault->decrypt($entry, DOCUMENT_ID);
    })->throws(DecryptionFailed::class);

    it('will not unwrap a key copied onto another document', function (): void {
        $entry = $this->vault->encrypt(plaintextFile('hello'), DOCUMENT_ID);

        $this->vault->decrypt($entry, OTHER_DOCUMENT_ID);
    })->throws(DecryptionFailed::class);

    it('will not decrypt another document\'s file with this document\'s key', function (): void {
        $mine = $this->vault->encrypt(plaintextFile('mine'), DOCUMENT_ID);
        $theirs = $this->vault->encrypt(plaintextFile('theirs'), OTHER_DOCUMENT_ID);

        readAll($this->vault->decrypt(new VaultEntry($theirs->path, $mine->wrappedKey), DOCUMENT_ID));
    })->throws(DecryptionFailed::class);

    it('rejects a master key that is not 32 bytes', function (string $key): void {
        new SodiumDocumentVault($key, '/tmp');
    })->with(['too short' => str_repeat('k', 31), 'too long' => str_repeat('k', 33)])
        ->throws(VaultException::class, 'LETTERBRIDGE_VAULT_KEY');

    it('rejects a missing or non-base64 master key', function (?string $encoded): void {
        SodiumDocumentVault::fromBase64($encoded, '/tmp');
    })->with(['missing' => null, 'not base64' => '***not-base64***'])
        ->throws(VaultException::class);

    it('accepts a base64-encoded 32-byte key', function (): void {
        expect(SodiumDocumentVault::fromBase64(base64_encode(random_bytes(32)), '/tmp'))
            ->toBeInstanceOf(SodiumDocumentVault::class);
    });
});

it('deletes the encrypted file', function (): void {
    $entry = $this->vault->encrypt(plaintextFile('hello'), DOCUMENT_ID);

    $this->vault->delete($entry);

    expect(file_exists(vaultFile($this, $entry)))->toBeFalse();
});

describe('text', function (): void {
    beforeEach(function (): void {
        $this->entry = $this->vault->encrypt(plaintextFile('the letter'), DOCUMENT_ID);
    });

    it('decrypts exactly the text it encrypted', function (string $text): void {
        $ciphertext = $this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', $text);

        expect($this->vault->decryptText($this->entry, DOCUMENT_ID, 'page:1', $ciphertext))->toBe($text);
    })->with([
        'empty' => '',
        'English' => 'Amount due: $123.45. Due December 22.',
        'Vietnamese' => 'Hạn chót thanh toán: 22 tháng 12',
        'long' => str_repeat("Fecha de vencimiento: 22 de diciembre.\n", 2_000),
    ]);

    it('writes versioned ciphertext that does not contain the text', function (): void {
        $ciphertext = $this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', 'Account TEST-0000-0000');

        expect($ciphertext)->toStartWith('t1:')
            ->and($ciphertext)->not->toContain('TEST-0000')
            ->and(base64_decode(substr($ciphertext, 3), true))->not->toContain('TEST-0000');
    });

    it('uses a fresh nonce every time', function (): void {
        expect($this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', 'same'))
            ->not->toBe($this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', 'same'));
    });

    it('will not decrypt text moved to another page', function (): void {
        $ciphertext = $this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', 'page one');

        $this->vault->decryptText($this->entry, DOCUMENT_ID, 'page:2', $ciphertext);
    })->throws(DecryptionFailed::class, 'another document or purpose');

    it('will not decrypt text moved to another document, even with that document\'s key', function (): void {
        $ciphertext = $this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', 'mine');
        $other = $this->vault->encrypt(plaintextFile('another letter'), OTHER_DOCUMENT_ID);

        $this->vault->decryptText($other, OTHER_DOCUMENT_ID, 'page:1', $ciphertext);
    })->throws(DecryptionFailed::class);

    it('detects a changed byte', function (): void {
        $ciphertext = $this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', 'hello there');
        $bytes = (string) base64_decode(substr($ciphertext, 3), true);
        $bytes[30] = $bytes[30] ^ "\x01";

        $this->vault->decryptText($this->entry, DOCUMENT_ID, 'page:1', 't1:'.base64_encode($bytes));
    })->throws(DecryptionFailed::class);

    it('rejects ciphertext that is not in its format', function (string $ciphertext): void {
        $this->vault->decryptText($this->entry, DOCUMENT_ID, 'page:1', $ciphertext);
    })->with([
        'no version' => 'aGVsbG8=',
        'wrong version' => 't2:aGVsbG8=',
        'not base64' => 't1:***',
        'too short' => 't1:'.base64_encode(random_bytes(30)),
    ])->throws(DecryptionFailed::class);

    it('cannot be decrypted with a different master key', function (): void {
        $ciphertext = $this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', 'hello');
        $otherVault = new SodiumDocumentVault(random_bytes(32), $this->directory);

        $otherVault->decryptText($this->entry, DOCUMENT_ID, 'page:1', $ciphertext);
    })->throws(DecryptionFailed::class, 'unwrapped');

    it('is encrypted with the file key, not the master key', function (): void {
        $ciphertext = $this->vault->encryptText($this->entry, DOCUMENT_ID, 'page:1', 'hello');
        // Re-encrypting the file gives the same document a new file key under
        // the same master key; text from the old key must not decrypt with it.
        $this->vault->delete($this->entry);
        $reEncrypted = $this->vault->encrypt(plaintextFile('the letter'), DOCUMENT_ID);

        $this->vault->decryptText($reEncrypted, DOCUMENT_ID, 'page:1', $ciphertext);
    })->throws(DecryptionFailed::class, 'another document or purpose');
});

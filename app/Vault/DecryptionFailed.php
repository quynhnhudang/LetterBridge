<?php

declare(strict_types=1);

namespace App\Vault;

/**
 * Deliberately vague: the message never includes key material or file content.
 */
final class DecryptionFailed extends VaultException
{
    public static function wrappedKey(): self
    {
        return new self('The file key could not be unwrapped: wrong master key, wrong document, or a changed key.');
    }

    public static function content(): self
    {
        return new self('The encrypted file failed its integrity check: it was changed or is not this document\'s file.');
    }

    public static function truncated(): self
    {
        return new self('The encrypted file ended early: it was cut short.');
    }

    public static function text(): self
    {
        return new self('The encrypted text failed its integrity check: it was changed or belongs to another document or purpose.');
    }
}

<?php

declare(strict_types=1);

namespace Letterbridge\Domain;

/**
 * The languages Letterbridge can show its interface and send messages in.
 * The backing value is the locale code Laravel uses for translation files.
 */
enum Language: string
{
    case English = 'en';
    case Vietnamese = 'vi';
    case Spanish = 'es';

    /**
     * The language's name written in that language, so a person can find
     * their own language in a list even if they cannot read the others.
     */
    public function nativeName(): string
    {
        return match ($this) {
            self::English => 'English',
            self::Vietnamese => 'Tiếng Việt',
            self::Spanish => 'Español',
        };
    }
}

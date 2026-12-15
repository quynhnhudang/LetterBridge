<?php

declare(strict_types=1);

namespace App\Translation;

/**
 * Whether a language's interface text still holds machine translations that
 * no person has checked (decision D19). Each translated string has a status
 * in lang/review/{locale}.json: "machine" until a reviewer marks it "reviewed".
 */
final class TranslationReview
{
    public static function hasUnreviewed(string $locale): bool
    {
        $file = lang_path("review/{$locale}.json");

        if (! is_file($file)) {
            return false;
        }

        $statuses = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        return is_array($statuses) && in_array('machine', $statuses, true);
    }
}

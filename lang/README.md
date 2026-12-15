# Translations

The interface is written in English. Vietnamese and Spanish translations live here:

| File | What it holds |
| --- | --- |
| `vi.json`, `es.json` | Every interface string, keyed by its English text |
| `vi/*.php`, `es/*.php` | Laravel's own messages (validation, login, password reset, pagination), with the same keys as `en/*.php`, plus `validation.attributes`: the name of each form field as it appears in error messages |
| `review/vi.json`, `review/es.json` | A review status for every translated string |

## Review status

Every translated string starts as `"machine"`: a machine translation that no person has checked. While any string in a language is still `"machine"`, pages in that language show a short note saying so, in that language.

To review, read each string in context (on the page where it appears), fix the translation in `vi.json` or `vi/*.php` if needed, and change its status in `review/vi.json` to `"reviewed"`. The keys in the review file are the JSON keys, and `file.key` for the PHP files (for example `validation.required` or `validation.attributes.email`).

## Notes for reviewers

- The Spanish uses the formal *usted*, because many readers are older relatives. Change it consistently if you prefer *tú*.
- Amounts stay in the US format ("$1,234.56") in every language; dates follow the language.
- "Helper" and "Member" are role names: "Người hỗ trợ" / "Thành viên" and "Ayudante" / "Miembro".

## Rules the tests check

`tests/Feature/TranslationsTest.php` fails, listing what is wrong, when:

- a string the interface uses is missing from a translation (for example after adding a new `__('…')`);
- a translation drops or renames a placeholder such as `:date` or `:count`;
- a form field that can show an error has no translated name;
- a translated string has no review status, or a status belongs to a string that no longer exists.

Strings with a count (`trans_choice`) keep the `singular|plural` form, even when the language uses the same word for both.

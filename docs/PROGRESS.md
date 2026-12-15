# Progress

## Done

### Phase 1: Foundation

- Laravel 13 on PHP 8.5 with Sail (MySQL 8.4, Mailpit). The app image adds poppler-utils and Tesseract with the Vietnamese and Spanish language packs.
- Pint (with `declare_strict_types`), PHPStan level 6 with Larastan, Pest 4, and GitHub Actions running all three on pull requests.
- `src/Domain` (`Letterbridge\Domain`): `Language`, `HouseholdRole`, `DocumentStatus`, `MembershipRules`, and an architecture test that keeps the domain free of Laravel.
- Accounts with Fortify and our own Blade views: registration with an interface language, email verification, password reset, and login throttling.
- Households: create one, invite by email with a signed link that expires after 7 days and works once, accept, and change roles, languages and time zones. Only Helpers can manage people, and a household can never lose its last Helper.
- Encrypted documents: upload a PDF, JPEG or PNG (checked by content, 10 MB maximum). Photos are re-encoded to remove metadata, scaled down to 3,300 pixels on the long edge, and turned upright. Duplicates are refused by SHA-256. Files are stored with envelope encryption (libsodium) and downloaded through an authorized streaming route.
- Append-only activity log for household creation, membership changes, uploads and downloads.
- Form errors are linked to their fields for screen readers (`aria-describedby` and `aria-invalid`), checked by `FormErrorsTest`, whose guard fails if a form gains an unlinked error.
- Pages say `<html lang="en">` until a translation file exists for the user's language (`lang/{locale}.json` or `lang/{locale}/`), so screen readers use a voice that matches the text.
- Tests: domain, vault, image cleaning, authentication, households, invitations, uploads, downloads, activity log, cross-household isolation for every household route, and one end-to-end family journey.

## Next

Phase 2 (to be confirmed): `ReadDocument` job (pdftotext, then Tesseract for scans), per-page text storage, htmx status polling, and the first end-to-end pipeline test against `tests/Fixtures/sample-letter.pdf`.

## Known issues

- Vietnamese and Spanish interface translations do not exist yet. All interface text goes through `__()`, so pages show in English until `lang/vi.json` and `lang/es.json` are added (with review notes in `lang/README.md`).
- See "Known limitations" in [SECURITY.md](SECURITY.md).

### Remediation plan (found in the Phase 1 review, not fixed yet)

| Severity | Issue | Suggested fix |
| --- | --- | --- |
| Minor | Emails use Laravel's built-in mail layout, whose `<html lang>` is the mail's locale. Invitations are sent in the invitee's language, so a Vietnamese invitee's English email says `lang="vi"` | Publish the mail layout and apply the same rule as pages, or fix with the translations (R6) |
| Minor | `ActivityLog::truncate()` and `ActivityLog::query()->toBase()->update()` bypass the append-only builder, as raw `DB::table()` queries do. A trigger would not stop `TRUNCATE` | See Later: trigger plus database privileges |
| Minor | `TenantIsolationTest`'s guard compares a hand-kept list of route names, so it cannot prove each listed route really has an isolation test | Accept, or check each route against a data set of requests |
| Optional | Hint text under a field (for example "At least 12 characters") is not linked to its field, so screen readers may not read it | Add the hint's id to the field's `aria-describedby` |
| Optional | Removing a member happens on one click, with no confirmation step | Add a confirmation page or a confirm checkbox |
| Optional | The repeated "Edit" links on the household page do not say whose row they edit, for screen readers | Add the member's name as visually hidden text |
| Optional | A failed decryption shows Laravel's generic 500 page | A plain-language error page for downloads |
| Optional | Accepting an invitation when already in a household (only reachable by a double submit or a race) shows a bare 403 page, while the invitation page itself explains it with a 409 | Show the same explanation on both |

## Decisions

| Decision | Why | Where |
| --- | --- | --- |
| Framework-free domain core in `src/Domain` | Unit-testable and explainable without Laravel | [ADR 0001](adr/0001-plain-php-domain-core.md) |
| Vault file format and key wrapping | Per-file keys, authenticated chunks, keys bound to their document | [ADR 0002](adr/0002-vault-file-format-and-key-wrapping.md) |
| Fortify for authentication | Official, headless, works with plain Blade | [ADR 0003](adr/0003-fortify-for-authentication.md) |
| Stay on PHP 8.5 although 8.6.0 was released on 2026-11-19 | The brief specifies 8.5, and tools often need time to support a new PHP version | This file |
| One household per user for now | Simple "current household" and tenant scoping. A unique index on `household_members.user_id` enforces it. | Migration `create_households_table` |
| No `duplicate` document status | A duplicate is refused before a row exists, so the status could never be stored (the unique index would reject it) | `DocumentStatus` |
| New `household_invitations` table | A signed URL proves integrity and expiry, but it cannot be made single-use or matched to an email by itself | Migration `create_households_table` |
| Invite form checks only this household | Checking other households would let a Helper find out which addresses have accounts | `StoreInvitationRequest` |
| Any member can upload; only Helpers manage people | A parent should be able to photograph a letter themselves | `HouseholdPolicy` |
| `original_name` encrypted with Laravel's `encrypted` cast | File names can reveal what a letter is about | `Document` |
| Hash the original upload, not the re-encoded image | Re-encoding is not guaranteed to give the same bytes twice | `StoreDocument` |
| Language and time zone live on the membership; `users.locale` is the interface language | Reminders are per household member; the interface is per person | Migrations |
| `activity_log` has no foreign keys | The audit trail must outlive what it describes | Migration `create_activity_log_table` |
| `tests/` excluded from PHPStan | Pest's API uses magic methods PHPStan cannot follow, and suppressing errors is not allowed | `phpstan.neon` |
| Tailwind and Bunny Fonts removed | The brief asks for minimal CSS, and fonts from a third party leak visits | `package.json` |
| Uploads use the `FileType` enum, not `DocumentType` | `DocumentType` is reserved for the kind of letter (bill, insurance…) | `app/Uploads/FileType.php` |
| CI installs PHP with `shivammathur/setup-php`, pinned to the commit of release 2.40.0 | Prebuilt PHP and extensions install in seconds. Pinning to a commit SHA means a moved or replaced `v2` tag cannot change what runs in CI. Update the SHA deliberately when upgrading. | `.github/workflows/ci.yml` |
| Scale stored images to 3,300 pixels on the long edge, before rotating | Cleaning a 48 MP photo peaked at 425 MB; now 273 MB. About 300 DPI on a letter page is enough for OCR. | [ADR 0004](adr/0004-scale-down-stored-images.md) |
| Failed queries are logged by class, SQLSTATE, MySQL error number and table or constraint name only | The SQL, its values and MySQL's message can all contain personal data | `app/Logging/QueryFailureContext.php`, `bootstrap/app.php` |
| MIT license | A public portfolio project: anyone may read and reuse the code if they keep the copyright notice | `LICENSE`, `composer.json` |

## Later

- Two-factor authentication and passkeys (Fortify supports both; switched off for now).
- Profile and password changes, and letting members change their own language and time zone.
- Revoking and resending invitations.
- Vault master-key rotation (re-wrap file keys under a new key; the `v1:` prefix leaves room for this).
- A MySQL trigger that refuses UPDATE and DELETE on `activity_log`, closing the raw-query gap. Triggers do not fire for `TRUNCATE`, so the application's database user would also need to lose the `DROP` privilege (which `TRUNCATE` requires).
- An activity page for Helpers.
- Removing PDF metadata (author, creator) on upload.
- Deleting documents by destroying their wrapped key ("crypto-shredding").
- Several households per user, with a household switcher.
- Vietnamese and Spanish interface translations.

### Phase 3

- **R5:** the invitation email is sent during the request, after the invitation is saved. If the mail server fails, the person sees an error although the invitation exists. Queue the mail (the database queue arrives in Phase 2) so a failure is retried instead.
- **R6:** there are no `lang/` files, so "Vietnamese" and "Spanish" pages and emails are in English. Add `lang/vi.json` and `lang/es.json`, reviewed by a native speaker.

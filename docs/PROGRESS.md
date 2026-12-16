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

### Phase 2A: Reading

- Domain: `DocumentStatus::canTransitionTo()` and `isBeingProcessed()`, `ReadFailure` (unreadable, too many pages, processing error), and `TextAmount`, which counts words to spot pages with almost no text.
- Vault: `encryptText()` and `decryptText()` encrypt text with each document's own file key ([ADR 0005](adr/0005-encrypt-extracted-text-with-the-file-key.md)).
- `document_texts` table (one encrypted row per page, with how it was read and a word count) and `documents.failure_reason`.
- `app/Reading`: page count with pdfinfo, the text layer with pdftotext, and OCR with Tesseract for photos and for PDF pages with too little text (drawn with pdftoppm). OCR uses English plus the household members' languages. Everything runs in a private temporary folder that is always deleted; `reading:prune-workspaces` removes leftovers hourly.
- Jobs: `ReadDocument` (3 tries, 5-minute limit, unique per document, safe to run twice) is queued after each upload, then `ExtractFields`, which in 2A only moves the document to "needs review".
- Document page with a live status: htmx asks every 2 seconds, gets 204 while nothing changed and 286 with the final message, inside an `aria-live` region. Without JavaScript, a Refresh link appears. Uploads now redirect to this page, and the household page shows each letter's status.
- When the session has expired, any htmx request (such as the status poll) gets 401 with `HX-Redirect`, so the whole browser goes to the login page instead of the login page being swapped into the status area.
- "Try again" for Helpers on a letter that failed on our side (`processing_error`): it goes back to "waiting to be read", is queued again, and the retry is logged. Unreadable letters and files with too many pages keep their message, because they need a new photo or file. Members see that a Helper can retry.
- A `queue` service in `compose.yaml` runs the worker with `sail up`, and a `scheduler` service runs `schedule:work`, so the hourly clean-up of leftover reading folders happens locally too. CI installs Poppler, Tesseract (eng, vie, spa) and DejaVu fonts.
- Tests: transitions, text encryption, readers with faked tools, the job (including running twice, retries, failures and logs), the status page and fragment, isolation for the new routes, and real-tool tests on the sample bill, a drawn photo, a scanned PDF and a page of speckles.

### Phase 2B: Extraction and review

- Domain: `Money` (cents, parsing "$1,234.56"), `DueDate` (a calendar day in the household's time zone, with its deadline at 23:59:59 local time), `SourceSpan`, `ProposedField` with a `Confidence`, `ExtractionResult`, `ObligationStatus` (open, done, dismissed) and the review permissions on `HouseholdRole`.
- `RuleBasedExtractor`: labelled patterns in English, Spanish and Vietnamese for the letter type, sender, amount, due date, account reference and action required. Each proposal points at where it was found and says how sure it is ([ADR 0006](adr/0006-rule-based-extraction-with-source-spans.md)).
- Ten synthetic sample letters (seven PDFs, three photos; five letter types; three languages) with their correct answers in `tests/Fixtures/letters` (decision D5: no new package).
- Tables `extractions`, `extracted_fields` (values and corrections encrypted with the file key), `counterparties` and `obligations`. `ExtractFields` now proposes fields after reading and logs only how many were found and flagged.
- Review page for Helpers: each field prefilled with its proposal, guesses flagged, a link to the highlighted place in the letter's text, and plain-language errors linked to their fields. Confirming records each field as accepted or corrected, saves the sender, creates the deadline and marks the letter confirmed, in one transaction. A second confirm changes nothing.
- Deadlines page: open, done and dismissed tabs, soonest first. Any member may mark a deadline done; only Helpers may dismiss one (decision D7). Both are logged.
- Tests: value objects, the extractor, the sample letters (perfect text and real tools), extraction, the review page (including escaping), confirming, the deadlines page, and isolation for every new route.

### Phase 3A: Fixing reviews, invitations and languages

- Reopen for review: a Helper can send a confirmed letter back to "needs review". Its open deadline is dismissed (a done one stays done), the review page shows what was confirmed last time with the original finding underneath, and every round of review is kept ([ADR 0007](adr/0007-review-rounds.md)). Logged as `document.reopened`.
- The invitation email is queued (R5): a mail server that is down means up to three tries (after 1 and 5 minutes), not an error page. If all three fail, the household page says "Email couldn't be sent" next to the invitation (D26), and the Helper can invite the same address again.
- Groundwork for translations: Laravel's language files are published to `lang/en`; `TranslationsTest` collects every interface string (our code and views, the Laravel emails we send, exception messages shown to people, role names) and fails when a translation misses one, changes a placeholder, lacks a field name for error messages, or has a string without a review status. Pages in a language with unchecked machine translations say so, in that language (D19). Dates follow the page's language. See [lang/README.md](../lang/README.md).
- Vietnamese and Spanish translations of every page, form error and email, including Laravel's own messages and the names of form fields in error messages (R6). Every string is a machine translation marked "machine" for review. Vietnamese invitation emails are now in Vietnamese, so their `lang="vi"` is right (this closes the mail-layout item from the Phase 1 review).

### Phase 3B: Reminders, summaries, activity and the API

- Emails in a language with unchecked machine translations carry the same note as pages, in that language, starting with the invitation email.
- Failed queue jobs are deleted after a week (`queue:prune-failed --hours=168`, daily), because a failed email's payload holds the recipient's address.
- Deadline reminders (D15–D18): every member with reminders on gets an email 7 days and 1 day before each open deadline, at 08:00 in their own time zone, in their language. `reminders:send` runs every 15 minutes, claims each reminder once (`reminder_deliveries`) and queues it; a reminder more than 24 hours late is skipped. The email holds only the kind of letter, the due date, the household's name and a link. A Helper can turn a member's reminders off on the member's settings page; the household page shows "Reminders off". See [ADR 0008](adr/0008-reminder-delivery.md).
- Summaries for Members (D27): a confirmed letter's page starts with a short "In short" summary ("Sample Power Co. sent a bill. Pay $87.12 by January 15, 2027. It is still to do."), in the reader's household language. It is built only from the confirmed deadline and fixed sentences, with no AI and no letter text, and its 22 sentences are marked "machine" in Vietnamese and Spanish like every other string.
- Activity page for Helpers (D25): `/households/{household}/activity` lists what happened, newest first, 50 entries a page, as one plain sentence each ("Linh uploaded a letter.") in the Helper's language, with the time in the household's time zone. It links to the letter, deadline or person when they still exist. It shows no IP addresses and none of the recorded values, and people who have left the household appear only as "someone who has left". Members get 403 and outsiders 404.
- API (D22–D24): Laravel Sanctum, installed with `php artisan install:api`. Any member creates personal access tokens on the API tokens page (`obligations:read`, `obligations:write`), sees each once, and can revoke it; tokens expire after 90 days and are deleted a day later. `/api/v1` lists households, lists and shows deadlines, marks them done or (Helpers) dismissed, and shows a letter's status, under the same policies as the web pages. See [docs/API.md](API.md) and [ADR 0009](adr/0009-api-tokens.md).
- Actions taken with an API token are marked `"via": "api"` in the activity log, and the activity page says "(through the API)", so a Helper can tell a script's action from a person's.

### Phase 5: Polish and presentation

- Demo data: `sail artisan db:seed --class=DemoSeeder` creates a fictional household (a Helper and a Member) with letters at every status, through the real upload, reading, review and deadline code, so the letters are encrypted and the activity log fills itself. It refuses to run in production, and does nothing if the demo data is already there.
- Screenshots of the demo household at desktop (1280 px) and phone (390 px) width, and a demo GIF of a letter going from upload to deadline, in `docs/images/`. They were taken with Playwright, pngquant and gifski, run from outside the repository.
- The README was rewritten for a first-time reader, with a five-command quick start that ends with the demo data. New: [ARCHITECTURE.md](ARCHITECTURE.md) (the upload-to-reminder flow and the data model, checked against the migrations) and [TESTING.md](TESTING.md) (suites, counts, guards and what is checked by hand).
- Consistency pass: the ADRs, SECURITY.md and this file were checked against the code, and the docs were corrected where they differed.
- Two small CSS fixes found while taking the screenshots: on narrow phones the header menu moves to its own row instead of breaking mid-menu (most visible in Vietnamese), and the summary box no longer has extra space above its heading.

### Phase 6: Finish line

- PHPStan raised from level 6 to level 8, with no baseline and no ignored errors. Levels 7 and 8 found the same 8 errors, all about union types, and they were fixed in the code (`ActivityLink`, `LetterSummary`, `ActivityFeed`).
- The seven issues from the Phase 1 review are fixed:

| Issue | Fix |
| --- | --- |
| `ActivityLog::truncate()`, `ActivityLog::query()->toBase()->update()` and raw `DB::table()` queries got past the append-only builder | `truncate()` throws, and MySQL triggers refuse updates and deletes from any code or client ([ADR 0010](adr/0010-append-only-log-enforced-in-mysql.md)). A trigger cannot stop `TRUNCATE TABLE`, so [SECURITY.md](SECURITY.md) says which privileges to remove in production |
| `TenantIsolationTest`'s guard compared a hand-kept list of route names | A data set holds an outsider request for every household route, each must get 404, and the guard fails when a route has none |
| Hint text under a field was not linked to it | Hints are part of the field's `aria-describedby`, and a guard in `FormErrorsTest` fails on a hint that is not linked |
| Removing a member took one click | A confirmation page names the member and offers Remove or Cancel |
| The "Edit" links on the household page did not say whose row they edit | Each link has the member's name as visually hidden text |
| A failed decryption showed Laravel's generic 500 page | A plain-language page, still with status 500. The log gets only the document ID and the exception's class |
| Accepting an invitation when already in a household showed a bare 403 | Accepting now answers with the invitation page's own explanation and status: 409 here, and also 410 for a used or expired invitation and 403 for another account |

- A test that failed now and then was fixed: it checked that an encrypted correction did not contain "90", which random base64 text does in about 1.5% of runs (294 of 20,000 measured). It now checks for the whole value, "90.00".
- Phase 4 was skipped, and the unused `households.ai_processing_enabled` column dropped (see Next).

## Next

Phase 4 (an optional AI extractor) was skipped on purpose. Today letters are read on the server with pdftotext and Tesseract, and their text is not sent to any outside service. An AI extractor would send it to one, which needs each household's consent, a provider's data terms and an ongoing cost. Its results can also vary between runs, and comparing it with the rules on the ten sample letters would not measure accuracy either. The unused `households.ai_processing_enabled` column was dropped. Phase 4 is listed under "Later".

The next work is reviewing the Vietnamese translation, starting with the main pages: upload, review, deadlines and the invitation email.

## Known issues

- The Vietnamese and Spanish translations are machine translations that no person has checked yet: every string is marked "machine" in `lang/review/`, and pages in those languages say so. The Spanish uses the formal *usted*. The Vietnamese is to be reviewed by the project owner; the Spanish needs a reviewer (D20).
- See "Known limitations" in [SECURITY.md](SECURITY.md).
- If no queue worker is running, the status page keeps saying "Waiting to be read…" and keeps asking every 2 seconds.
- Extraction accuracy on real letters is unknown. On the ten sample letters, perfect text gives 60 of 60 fields right and the real tools 59 of 60 (OCR read "học" as "hoc" in one photo), but the rules were written alongside those letters, so these numbers do not measure real-world accuracy.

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
| Encrypt page text (and later field values) with each document's file key (D4) | A leaked `APP_KEY` reveals no letter content, and master-key rotation stays a re-wrap | [ADR 0005](adr/0005-encrypt-extracted-text-with-the-file-key.md) |
| No new package for sample letters (D5) | Text PDFs are built by hand like the existing fixture; photos are drawn with GD | Phase 2B; `tests/Feature/Reading/RealToolsTest.php` already draws its pages |
| Phase 2 is built in two parts, with a report after 2A (D6) | Smaller steps to review | This file |
| Any member may mark an obligation done; only Helpers may dismiss it (D7) | Paying a bill is something anyone can report, but dismissing hides a deadline from everyone | Phase 2B |
| Obligation fields stored unencrypted: due date, amount, counterparty name, last 4 of the account (D8) | Sorting, lists and reminders need them; the full list and the risks are in SECURITY.md | [SECURITY.md](SECURITY.md#what-is-stored-unencrypted-decision-d8) |
| A `queue` service in `compose.yaml` running `queue:listen` (D9) | Starts with `sail up`, and loads fresh code for every job, so no one debugs stale code | `compose.yaml` |
| 10 pages per document; a page or document with fewer than 10 words counts as almost no text (D10) | Measured with Tesseract 5.3: blank pages and noise give 0 words, speckles 1, and even a short letter more than 20. The sample bill has 12. | `config/letterbridge.php` |
| A "word" is a run of two or more letters | OCR noise is mostly punctuation, digits and stray single letters; letters include accents and combining marks, so Vietnamese counts like English | `TextAmount` |
| Job timeout 300 s, `queue:listen --timeout=330`, database queue `retry_after` raised from 90 to 360 s | The queue hands a job to a second worker after `retry_after`, so it must be longer than any job, and the listener must not stop a job before its own timeout does | `ReadDocument`, `compose.yaml`, `config/queue.php` |
| No `TextReader` interface (the plan had one) | `Process::fake()` replaces the tools in tests, so an interface had nothing to swap | `app/Reading` |
| Polling sends the status it shows; the server answers 204 if unchanged, 286 when finished | htmx does not swap on 204, so screen readers do not hear the same status again; 286 swaps in the result and stops polling (checked in the htmx 2.0.11 source) | `DocumentController::status` |
| The family journey test reads the sample bill with the real pdftotext | One test covers the whole path from upload to "ready for review" | `tests/Feature/FamilyJourneyTest.php` |
| "Try again" only for `processing_error`, only for Helpers; a failed document may go back to `uploaded` (decision before 2B) | Reading the same file again cannot fix an unreadable photo or a file that is too long. Retrying runs the tools again, so it shares the upload rate limit. | `DocumentStatus::canRetry()`, `RetryReading`, `DocumentPolicy::retry` |
| A `scheduler` service in `compose.yaml` running `schedule:work` (decision before 2B) | The clean-up of leftover plaintext folders only helps if the schedule actually runs | `compose.yaml` |
| An htmx request without a valid session gets 401 and `HX-Redirect` to the login page (decision before 2B) | The browser follows redirects inside htmx requests silently, so a redirect would put the login page inside the status area. htmx acts on `HX-Redirect` before it looks at the status code (checked in the htmx 2.0.11 source). After logging in, the person lands on their dashboard, not back on the letter, because the poll's URL is a fragment. | `bootstrap/app.php` |
| Rules, not AI, propose fields in Phase 2; each proposal has a source span and a confidence | Explainable and testable, and the Helper sees why each value was proposed | [ADR 0006](adr/0006-rule-based-extraction-with-source-spans.md) |
| A due date is a calendar day in the household's time zone, stored as 23:59:59 that day, converted to UTC | "Due January 15" means the whole of January 15 where the family lives, also across daylight-saving changes | `DueDate`, `ConfirmReview` |
| Only the last 4 letters or digits of an account reference go into `obligations` | Enough to tell two accounts apart (D8); the full reference stays encrypted in `extracted_fields` | `ConfirmReview` |
| Senders are saved per household by exact name (`counterparties`) | Groups later letters from the same sender without fuzzy matching, which could merge two different senders | `ConfirmReview` |
| A field the rules did not find but the Helper filled in is stored as a correction of an empty proposal | Every confirmed value has a row with a review status, so corrections can be counted | `ConfirmReview` |
| Confirming locks the document row and requires "needs review" | A double click or two Helpers at once create one deadline, not two | `ConfirmReview` |
| Due dates on the deadlines page are shown in the household's time zone | The due day was confirmed in that time zone; showing it in another could move it to a different day | `obligations/index.blade.php` |
| Tests log to the `null` channel (`LOG_CHANNEL=null` in `phpunit.xml`) | Test runs no longer add entries to the development log. Log events still fire, so tests that check what is logged keep working. | `phpunit.xml` |
| Each review is a round (`reviews`, `field_reviews`); reopening dismisses an open deadline and keeps the history (D12, D13) | A wrong confirmation could not be fixed, and fixing it must not erase what was confirmed before | [ADR 0007](adr/0007-review-rounds.md) |
| A reopened letter's review page shows the last confirmed values, with the original finding as a hint (D14) | The Helper usually needs to fix one field, not redo them all | `LoadReview` |
| Fields are compared with the software's proposal in every round | "Corrected" keeps one meaning: the software got it wrong | `ConfirmReview` |
| Phase 3 is built in two parts, with a report after 3A (D11) | Smaller steps to review | This file |
| A failed invitation email is marked on the invitation (`email_failed_at`) and does not block a new invitation to the same address (D26) | The Helper needs to see the email never arrived, and to be able to try again without waiting 7 days for it to expire | `HouseholdInvitationMail::failed()`, `StoreInvitationRequest` |
| Every translated string has a review status (`lang/review/{locale}.json`), "machine" until a person checks it; the note on pages and in emails is itself translated (D19) | Machine translations of letters about money and health must not pass as checked, and readers must be told in a language they read | `lang/README.md`, `TranslationReview` |
| Dates are shown with Carbon's `isoFormat('LL')` | The format follows the page's language: "January 15, 2027", "15 tháng 1 năm 2027", "15 de enero de 2027". Amounts keep "$1,234.56" in every language (D21) | Views |
| The published `lang/en/*.php` files carry `declare(strict_types=1)` | Pint's rule applies to every PHP file; it changes nothing for files that only return an array | `pint.json` |
| Laravel's sample `custom` validation message removed from `lang/en/validation.php` | It is an example (`attribute-name.rule-name`), and every translation would otherwise have to carry it | `lang/en/validation.php` |
| Vietnamese error messages start with `:Attribute` where the field name begins the sentence | Laravel capitalises the field name there, so the sentence starts with a capital letter | `lang/vi/validation.php` |
| The Spanish translation uses the formal *usted* | Many readers are older relatives, and official letters use *usted*; the reviewer may decide otherwise | `lang/es.json` |
| Failed queue jobs are kept for 7 days | Long enough to look into a failure after a weekend; short enough that a failed email's address does not linger | `routes/console.php` |
| Reminders are claimed in `reminder_deliveries` (unique per deadline, member and kind) and checked again when sent (D15–D18) | A late or doubled scheduler run, or a retried job, cannot send a reminder twice, and a deadline marked done stops its queued reminders | [ADR 0008](adr/0008-reminder-delivery.md) |
| `reminders:send` runs every 15 minutes and looks 9 days ahead | At most 15 minutes after 08:00; 9 days covers the 7-day reminder in any time zone, plus a day's margin | `SendReminders` |
| Reminders that cannot be sent after 3 tries are not tried again | The delivery stays claimed without `sent_at`; trying again later would soon run into the 24-hour limit anyway | `SendReminder` |
| The summary is in the reader's household language, which can differ from the page's; it carries its own `lang` attribute and, if the page does not already show it, its own machine-translation note | D27 asks for the member's language; screen readers need `lang` to pick the right voice | `documents/show.blade.php`, `LetterSummary` |
| The summary leaves out the confirmed "what needs to be done" | It is in the letter's language, not the reader's, and D27 allows only confirmed values and templates | `LetterSummary` |
| Helpers see the summary too, in their own language | It shows them what Members read | `DocumentController::show` |
| The activity page names people who are no longer in the household only as "someone who has left", with no link | Someone who left, or was removed, should not stay on display to the household; the log itself still holds their user ID | `ActivityFeed` |
| The activity page shows none of the recorded values (page counts, file sizes, MIME types, round numbers), only the role for invitations and joins | Plain sentences are what Helpers need; the values stay in the log for investigating problems | `ActivityFeed` |
| The activity page pages with "Newer" and "Older" links (`simplePaginate`) | No count query over the whole log, and no page numbers to explain | `ActivityController` |
| The API accepts tokens only (`sanctum.guard` is `[]`) | Sanctum's default also accepts the web session, which would let any logged-in page call the API with the person's cookies, and treats such a session as having every ability | [ADR 0009](adr/0009-api-tokens.md) |
| Every API 404 is `{"message": "Not found."}` | Laravel's own message for a missing record names the model and ID, which differs from a denied record's, so outsiders could tell which IDs exist | `bootstrap/app.php` |
| A new token is shown in the response that creates it, not flashed through the session | Sessions are stored in the database unencrypted | `ApiTokenController::store` |
| The API returns the same deadline facts as the deadlines page (sender, amount, last 4 of the account) | D23 limits the API to deadlines; these are the deadline's own fields (D8), not letter text or extracted values | `ObligationResource` |
| `ActivityLogger` adds `"via": "api"` whenever the request was authenticated with a token | Every API action is marked, including ones added later, without each caller having to remember | `ActivityLogger` |
| 60 API requests a minute per token | Enough for scripts; one runaway script does not block a person's other tokens | `AppServiceProvider` |
| `laravel/framework` kept at 13.46.0 when adding Sanctum | `install:api` also upgraded the framework to 13.47.0; only Sanctum was approved, so the lock file was restored and only Sanctum added | `composer.lock` |
| The demo seeder reuses the sample letters in `tests/Fixtures/letters` and keeps one letter "waiting to be read" by dropping its reading job | No second copy of the letters; every status can be shown, including one a running queue worker would otherwise move on | `database/seeders/DemoSeeder.php` |
| The demo deadlines are due 5, 12 and 20 days after the day the seeder runs, in the household's time zone | The sample letters' dates are fixed and would soon be in the past. The Helper's confirmation corrects each due date, so the review records it as a correction, while the letter's text keeps its own date | `DemoSeeder::confirmAs()` |
| The demo password is published (`letterbridge-demo`) | It is demo data for a local machine; the seeder refuses to run when `APP_ENV=production` | `DemoSeeder` |
| Labels for letter types come from one place (`App\Translation\Labels`) | The review page, the deadlines page and the reminder email had to show the same words | `app/Translation/Labels.php` |
| CI pulls MySQL from Google's mirror of Docker Hub (`mirror.gcr.io/library/mysql:8.4`) | Docker Hub refused anonymous downloads from GitHub's shared runners (429 Too Many Requests, then an authentication error), so the tests never started. The mirror serves the same official image (same amd64 digest when checked) without a login. | `.github/workflows/ci.yml` |
| PHPStan at level 8, with no baseline, no `ignoreErrors` and no inline ignores | Errors are fixed in the code; anything that looks like a false positive is raised as a decision first | `phpstan.neon` |
| Sail's MySQL runs with `--log-bin-trust-function-creators=1` (A1) | The `activity_log` triggers can be created by the app's database user while binary logging stays on | [ADR 0010](adr/0010-append-only-log-enforced-in-mysql.md), `compose.yaml` |
| Removing a member asks for confirmation on its own page | It works without JavaScript, and the `DELETE` route stays as it was | `members/remove.blade.php` |
| A download that cannot be decrypted is not recorded in the activity log | Nothing reached the person | `DocumentDownloadController` |
| Phase 4 skipped on purpose | See Next | This file |
| MIT license | A public portfolio project: anyone may read and reuse the code if they keep the copyright notice | `LICENSE`, `composer.json` |

## Later

- Two-factor authentication and passkeys (Fortify supports both; switched off for now).
- Profile and password changes, and letting members change their own language and time zone.
- Revoking and resending invitations.
- Vault master-key rotation (re-wrap file keys under a new key; the `v1:` prefix leaves room for this).
- A retention policy for the activity log (D25): how long entries are kept, and how they are removed without breaking the append-only rule.
- Removing PDF metadata (author, creator) on upload.
- Deleting documents by destroying their wrapped key ("crypto-shredding").
- Several households per user, with a household switcher.
- Phase 4: an optional AI extractor, off by default and switched on per household. It needs an `Extractor` interface (today `ExtractFields` calls `RuleBasedExtractor` directly), consent wording, a provider's data terms, fakes for tests, an update to SECURITY.md, and letters the rules were not written alongside, to compare the two fairly.

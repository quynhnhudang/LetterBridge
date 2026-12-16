# Testing

647 tests (1,842 assertions) with Pest, plus Pint for code style and PHPStan (level 8, with Larastan) for static analysis. CI runs all three on every pull request and every push to `main` ([`.github/workflows/ci.yml`](../.github/workflows/ci.yml)), on MySQL 8.4 with the same reading tools as the Sail image.

## Running them

Inside Sail, with the containers up:

| What | Command |
| --- | --- |
| Everything | `./vendor/bin/sail bin pest` |
| Unit tests only | `./vendor/bin/sail bin pest --testsuite=Unit` |
| Feature tests only | `./vendor/bin/sail bin pest --testsuite=Feature` |
| Real-tool tests | `./vendor/bin/sail bin pest tests/Feature/Reading/RealToolsTest.php tests/Feature/Reading/SampleLettersPipelineTest.php` |
| Isolation tests | `./vendor/bin/sail bin pest tests/Feature/TenantIsolationTest.php` |
| One test by name | `./vendor/bin/sail bin pest --filter="covers every route"` |
| Code style | `./vendor/bin/sail bin pint --test` |
| Static analysis | `./vendor/bin/sail bin phpstan analyse` |

Feature tests use a separate `testing` database, a fresh one for every test, and run queued jobs straight away (`QUEUE_CONNECTION=sync`). Each test gets its own empty vault folder and reading folder, deleted afterwards ([`tests/TestCase.php`](../tests/TestCase.php)). Every letter and image in the tests is synthetic ([`tests/Fixtures/README.md`](../tests/Fixtures/README.md)).

## What the suites cover

| Suite | Tests | Covers |
| --- | --- | --- |
| Unit (`tests/Unit`) | 203 | The domain core without Laravel: statuses and their transitions, roles and membership rules, money, due dates, the extraction rules (including the ten sample letters as perfect text), reminder times. Also the vault (37 tests: round trips, wrong keys, swapped and damaged files) and image cleaning. |
| Feature (`tests/Feature`) | 444 | The app through HTTP, jobs and commands: sign-up and login, households and invitations, uploads and downloads, reading, extraction, review and reopening, deadlines, summaries, reminders, the activity page, the API and its tokens, translations, form errors, logging, the demo seeder, and one end-to-end family journey. |
| Real-tool (part of Feature) | 13 | The real `pdfinfo`, `pdftotext`, `pdftoppm` and `tesseract`: a text PDF, a photo, a scanned PDF and a page of speckles, no plaintext files left behind, and the whole pipeline on each sample letter. Every other test fakes the tools. |
| Isolation (part of Feature) | 66 | [`TenantIsolationTest`](../tests/Feature/TenantIsolationTest.php): someone from another household gets 404 on every household page, form, document, deadline, the activity page and the API, including when they put another household's ID under their own household's URL. A data set holds 43 outsider requests, at least one for every household route. A refused retry or download writes nothing to the activity log. |

**About the sample letters.** The rules get every field of the ten sample letters right from perfect text, and the real-tool pipeline gets at least 17 of the 18 fields of the three photo letters through OCR. The rules were written alongside those letters, so these tests show that the rules do what they say. They do not measure accuracy on real mail, which is unknown.

## Guards

Some tests check the tests themselves, so that new code cannot slip past them:

- **Architecture test** ([`tests/Unit/ArchitectureTest.php`](../tests/Unit/ArchitectureTest.php)). `src/Domain` must not use Laravel or the app layer, must use strict types, and its classes must be final. No `dd`, `dump`, `ray`, `var_dump` or `print_r` anywhere. See [ADR 0001](adr/0001-plain-php-domain-core.md).
- **Route guard** (`covers every route that takes a household`, in `TenantIsolationTest`). It lists every web and API route with a `{household}` parameter and fails when one has no request in the outsider data set, or when the data set names a route that no longer exists. Every request in the data set is sent and must get 404, so a listed route is also tested.
- **Translation test** ([`tests/Feature/TranslationsTest.php`](../tests/Feature/TranslationsTest.php)). It collects every string the interface can show, from our code and views, the Laravel emails we send, exception messages shown to people and role names. It fails when a language misses one, a placeholder changes, a field name for error messages is missing, or a string has no review status (`machine` or `reviewed`).
- **Form errors guard** (`covers every view that shows field errors`, in [`tests/Feature/FormErrorsTest.php`](../tests/Feature/FormErrorsTest.php)). It fails when a form gains a field error that the tests do not check is linked to its field for screen readers. A second guard (`covers every view that shows a hint`) does the same for hint text under a field.

## Checked by hand only

These have no automated test:

- **The real queue worker and scheduler.** Tests run jobs synchronously and call commands directly. Checked by hand on a local Sail setup: letters read by the `queue` container, and a reminder claimed by `reminders:send`, sent by the `queue` container and received in Mailpit, with a second run sending nothing. The `scheduler` container's timing itself was not checked.
- **htmx in a real browser.** Tests check the status fragment's responses (204 while nothing changed, 286 when it is final), not the polling in a browser. It was watched in Chromium while recording the [demo GIF](images/demo.gif).
- **Layout at phone width and in each language.** Checked by eye in the [screenshots](images/), at 1280 and 390 pixels.
- **How emails look in a mail client.** Tests check their content and language, not their rendering.

Not checked yet:

- No test with a real screen reader is recorded. Accessibility is covered only by the tests for linked errors and hints, the member names hidden in the "Edit" links, the status region's `aria-live`, and the pages' `lang` attribute.
- No person has checked the Vietnamese and Spanish translations ([lang/README.md](../lang/README.md)).
- Extraction on real letters.

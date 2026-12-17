# Letterbridge

Turns photographed or scanned letters into tracked deadlines, explained in each family member's own language.

![A Helper uploads a letter, watches it being read, corrects one field, confirms it and sees the new deadline](docs/images/demo.gif)

## Why I built it

I have been my family's English interpreter since I was a child: reading the mail, filling in forms, and handling bills, banking and appointments. Later I became a certified medical interpreter for Vietnamese and Cantonese, and I saw how common this is in other immigrant families too.

Usually one bilingual person, often a child or a young adult, reads the English mail for their parents and grandparents. When that person is at school, at work or away, the letters wait. Deadlines get missed, and the parents can't tell on their own whether a letter is urgent. I wanted my parents to be able to see what a letter means and when it is due, in Vietnamese, even when I'm not home.

I also wanted to learn PHP and Laravel properly. I came from Python, C#, JavaScript and SQL, and I wanted to build something real instead of following a tutorial: background jobs, OCR, encryption, households kept apart from each other, accessibility and translations.

## What it does

- **Snap a letter, upload it from a phone.** Bills, insurance notices, school forms and appointment letters are stored encrypted.
- **It reads the letter for you.** Letterbridge finds who sent it, how much is owed, when it is due and what needs to be done, and shows where in the letter it found each one.
- **A person always checks.** A trusted family member (the *Helper*) corrects anything wrong. Nothing becomes a deadline until they confirm it.
- **Everyone understands it.** Family members get a short summary and email reminders, 7 days and 1 day before each deadline, in English, Vietnamese or Spanish.
- **The household stays in step.** Anyone can mark a deadline done, and Helpers can see who did what.

## Screenshots

| Checking what was found | A Member's summary, in Vietnamese | Deadlines |
| --- | --- | --- |
| <img src="docs/images/review-desktop.png" alt="Review page: the proposed fields next to the letter's text, with each found value highlighted" width="420"> | <img src="docs/images/summary-vi-phone.png" alt="A confirmed letter on a phone, with its short summary in Vietnamese" width="180"> | <img src="docs/images/deadlines-desktop.png" alt="Deadlines page with the open deadlines, soonest first" width="300"> |

More, at desktop (1280 px) and phone (390 px) width:
upload ([desktop](docs/images/upload-desktop.png), [phone](docs/images/upload-phone.png)),
live status ([desktop](docs/images/status-desktop.png), [phone](docs/images/status-phone.png)),
review ([phone](docs/images/review-phone.png)),
summary ([desktop](docs/images/summary-vi-desktop.png)),
deadlines ([phone](docs/images/deadlines-phone.png)),
activity ([desktop](docs/images/activity-desktop.png), [phone](docs/images/activity-phone.png)),
API tokens ([desktop](docs/images/api-tokens-desktop.png), [phone](docs/images/api-tokens-phone.png)).
Every person, company, address and account number in them is fictional.

## Architecture

```mermaid
flowchart LR
    people["Helpers and Members<br>(browser or phone)"] --> web["Laravel web app<br>Blade + htmx, Fortify"]
    scripts["Scripts with a token"] --> api["/api/v1<br>Sanctum"]
    web --> upload["Upload pipeline<br>type check, image cleaning,<br>duplicate check"]
    upload --> vault[("Vault<br>encrypted files")]
    upload --> queue[["Database queue"]]
    queue --> read["ReadDocument<br>pdftotext, Tesseract"]
    read --> extract["ExtractFields<br>rule-based proposals"]
    extract --> db[("MySQL<br>encrypted text and values")]
    web --> review["Review<br>a Helper confirms"]
    review --> db
    api --> db
    scheduler["Scheduler"] --> remind["reminders:send"]
    remind --> queue
    queue --> mail["Reminder emails"]
```

Business rules such as statuses, money, due dates and roles live in `src/Domain`, in plain PHP with no Laravel.
More detail, with the data model: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Stack

PHP 8.5 · Laravel 13 · MySQL 8.4 · Laravel Sail (Docker) with Mailpit · database queue and scheduler · Blade with htmx (no SPA) · Fortify · Sanctum · libsodium · Poppler (`pdftotext`) and Tesseract OCR · Pest · PHPStan with Larastan · Pint · GitHub Actions

## Quick start

You need Docker and Git, with ports 80, 1025, 3306, 5173 and 8025 free (if one is taken, see the [running notes](#running-notes)).

```sh
git clone https://github.com/quynhnhudang/LetterBridge letterbridge && cd letterbridge && cp .env.example .env
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/app" -w /app composer:2 install --ignore-platform-reqs --no-scripts
./vendor/bin/sail up -d --build
./vendor/bin/sail artisan vault:generate-key | head -n 1 | tr -d '\r' >> .env
./vendor/bin/sail composer setup && ./vendor/bin/sail artisan db:seed --class=DemoSeeder
```

1. Gets the code and creates `.env`.
2. Installs the PHP dependencies once, so `./vendor/bin/sail` exists.
3. Builds and starts the containers (the first build takes a few minutes).
4. Adds a new master key for the encrypted files (`LETTERBRIDGE_VAULT_KEY`) to `.env`.
5. Installs, migrates and builds the front end, then adds the demo household.

Open <http://localhost> and log in:

| Who | Email | Password |
| --- | --- | --- |
| Helper (checks letters, manages the household) | `demo-helper@example.test` | `letterbridge-demo` |
| Member (reads summaries in Vietnamese) | `demo-member@example.test` | `letterbridge-demo` |

Emails (reminders, invitations, verification links) appear in Mailpit at <http://localhost:8025>.
The demo data is fictional and for your machine only: the seeder refuses to run when `APP_ENV=production`.

### Running notes

- **A port is in use?** Set another one in `.env` and run step 3 again: `APP_PORT` (80, the app), `FORWARD_MAILPIT_DASHBOARD_PORT` (8025, Mailpit), `FORWARD_DB_PORT` (3306), `FORWARD_MAILPIT_PORT` (1025) or `VITE_PORT` (5173). With `APP_PORT=8080`, open `http://localhost:8080`.
- **Two copies on one machine?** Docker Compose names the containers after the folder, so a second checkout in another folder called `letterbridge` would replace the first one's containers. Clone it into a folder with another name, and give it other ports.
- **Background work.** `sail up` also starts a `queue` container, which reads uploaded letters and sends emails (`queue:listen` loads fresh code for every job), and a `scheduler` container (`schedule:work`), which sends reminders and cleans up. Watch them with `./vendor/bin/sail logs -f queue`. In production, run `php artisan schedule:run` every minute from cron instead. Without a queue worker, a letter stays "Waiting to be read…".
- **The vault key.** `LETTERBRIDGE_VAULT_KEY` encrypts every stored file's key. Step 4 adds it at the end of `.env`. Keep the key out of Git (`.env` is ignored). If you lose or change it, stored files cannot be decrypted: key rotation is not built yet.
- **Starting the demo again.** `./vendor/bin/sail artisan migrate:fresh`, then run the seeder again.
- **Reading tools.** `./vendor/bin/sail exec laravel.test pdftotext -v` and `./vendor/bin/sail exec laravel.test tesseract --list-langs` (eng, spa and vie).
- **Trying it from your phone.** Put the phone on the same Wi-Fi, set `APP_URL=http://<your computer's local IP>` in `.env`, run `./vendor/bin/sail npm run build`, and open that address on the phone. This is plain HTTP on your network, so upload only synthetic letters, such as those in [`tests/Fixtures/letters`](tests/Fixtures/letters).
- **Updating a checkout.** `./vendor/bin/sail up -d`, `./vendor/bin/sail composer install`, `./vendor/bin/sail artisan migrate`, `./vendor/bin/sail npm install` and `./vendor/bin/sail npm run build`.

## Engineering highlights

- **Business rules in plain PHP.** `src/Domain` has no Laravel imports, and an architecture test fails if one appears. [ADR 0001](docs/adr/0001-plain-php-domain-core.md), [ArchitectureTest](tests/Unit/ArchitectureTest.php)
- **Every letter encrypted with its own key.** Files are encrypted in authenticated chunks with libsodium. Each file key is wrapped by a master key and bound to its document, so swapped or damaged files are refused, and the text read from a letter is encrypted with the same file key. [ADR 0002](docs/adr/0002-vault-file-format-and-key-wrapping.md), [ADR 0005](docs/adr/0005-encrypt-extracted-text-with-the-file-key.md)
- **The software proposes, a person confirms.** Extraction rules record where each value was found, the review page highlights it, and every round of review is kept, corrections included. [ADR 0006](docs/adr/0006-rule-based-extraction-with-source-spans.md), [ADR 0007](docs/adr/0007-review-rounds.md)
- **Households cannot see each other.** Every household route answers an outsider with the same 404 as a household that does not exist, and a guard test fails when a new household route is missing from the isolation tests. [TenantIsolationTest](tests/Feature/TenantIsolationTest.php), [app/Policies](app/Policies)
- **A history that cannot be rewritten.** Every change is recorded in the activity log in the same transaction, and MySQL triggers refuse updates and deletes, even from raw queries. [ADR 0010](docs/adr/0010-append-only-log-enforced-in-mysql.md)
- **Each reminder is sent once, or not at all.** A reminder is claimed with a unique row before it is queued, checked again before sending, and skipped rather than sent more than a day late. [ADR 0008](docs/adr/0008-reminder-delivery.md)
- **Untrusted files handled with care.** Uploads are checked by content, photos are re-encoded to drop metadata and scaled down, and the reading tools run with argument arrays and time limits in a private folder that is always deleted. [ADR 0004](docs/adr/0004-scale-down-stored-images.md), [app/Uploads](app/Uploads), [app/Reading](app/Reading)

## Testing

```sh
./vendor/bin/sail bin pint --test        # code style
./vendor/bin/sail bin phpstan analyse    # static analysis (level 8)
./vendor/bin/sail bin pest               # tests
```

CI runs all three on every pull request. What each suite covers, and what is checked by hand only: [docs/TESTING.md](docs/TESTING.md).

## Security

Threat model, controls and known limitations: [docs/SECURITY.md](docs/SECURITY.md). The API: [docs/API.md](docs/API.md).

## Status and roadmap

Phases 1 to 3, 5 and 6 are complete: encrypted uploads, reading, extraction and review, deadlines, reminders, summaries, the activity page, the API, and the demo data and documentation. Phase 4 (an optional AI extractor) was skipped on purpose, so no letter text is sent to an outside service. Details: [docs/PROGRESS.md](docs/PROGRESS.md).

Limitations:

- **Extraction accuracy on real letters is unknown.** On the ten sample letters, the rules get 60 of 60 fields right from perfect text (59 of 60 with OCR), but the rules were written alongside those letters, so this does not measure accuracy.
- **The translations are machine translations** that no person has checked yet, and pages in Vietnamese and Spanish say so.
- **Not production-ready:** no two-factor authentication, no master-key rotation, one household per person, and no deployment setup.

## License

[MIT](LICENSE)

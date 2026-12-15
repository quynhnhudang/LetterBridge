# Letterbridge

Letterbridge turns photographed or scanned letters (bills, insurance notices,
school forms, appointment letters) into tracked deadlines, explained in each
family member's own language. The software proposes and a person confirms:
nothing becomes a deadline until a bilingual Helper in the household checks it.

**Status:** Phases 1 and 2 are complete, and Phase 3A; Phase 3B is in progress. Letterbridge stores
letters encrypted, reads them in the background (PDF text, or OCR for photos
and scans), and proposes the letter's type, sender, amount, due date, account
reference and action with rules that point at where each value was found.
A Helper checks and corrects the proposals, and confirming turns the letter
into a deadline the household can mark done; a wrong confirmation can be
reopened. Members get email reminders 7 days and 1 day before each deadline,
and a short summary of each confirmed letter in their own language; Helpers
can see everything that happened in the household. The interface is in
English, Vietnamese and Spanish (machine translations, marked for review).
Members can also read and update their deadlines through a small token-based
API ([docs/API.md](docs/API.md)). See [docs/PROGRESS.md](docs/PROGRESS.md).

## Why I built it

> _Placeholder: to be written by the author._

## Stack

PHP 8.5 · Laravel 13 · MySQL 8.4 · Laravel Sail (Docker) with Mailpit ·
Laravel's database queue · Blade with htmx · Laravel Fortify · Laravel Sanctum (API tokens) · libsodium ·
Poppler (pdftotext) and Tesseract OCR · Pest · PHPStan with Larastan · Pint ·
GitHub Actions.

## Running it locally

You need Docker and Git. Every command after step 2 runs inside the Sail containers.

```sh
# 1. Get the code and create your environment file
git clone <repository-url> letterbridge
cd letterbridge
cp .env.example .env

# 2. Install PHP dependencies once, so the ./vendor/bin/sail script exists
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/app" -w /app \
  composer:2 install --ignore-platform-reqs --no-scripts

# 3. Build and start the containers (the first build takes a few minutes)
./vendor/bin/sail up -d --build

# 4. Finish setup inside the PHP 8.5 container
./vendor/bin/sail composer install
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan vault:generate-key   # copy the printed line into .env
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm install
./vendor/bin/sail npm run build
```

Then open <http://localhost>. Emails (verification links and invitations)
appear in Mailpit at <http://localhost:8025>.

`sail up` also starts a `queue` container that reads uploaded letters in the
background (`php artisan queue:listen`). It loads fresh code for every job,
so code changes apply without restarting it. Watch it with
`./vendor/bin/sail logs -f queue`.

Updating an existing checkout? Run `./vendor/bin/sail up -d` (to create the
queue and scheduler containers), `./vendor/bin/sail composer install`, `./vendor/bin/sail artisan migrate`, `./vendor/bin/sail npm install`
and `./vendor/bin/sail npm run build`.

A `scheduler` container runs scheduled commands (`php artisan schedule:work`),
such as sending deadline reminders and removing temporary folders left behind
by a stopped worker. In
production, run `php artisan schedule:run` every minute from cron instead.

If step 3 says a port is already in use (often port 80, taken by a local web
server, or 3306, taken by a local MySQL), choose another one in `.env`, for
example `APP_PORT=8080` or `FORWARD_DB_PORT=3307`, run step 3 again, and open
<http://localhost:8080>.

Check that the reading tools are present:

```sh
./vendor/bin/sail exec laravel.test pdftotext -v
./vendor/bin/sail exec laravel.test tesseract --list-langs   # eng, spa and vie
```

### The vault key

`LETTERBRIDGE_VAULT_KEY` encrypts every stored document's key. Keep it out of
Git (`.env` is ignored). If you lose it, uploaded files cannot be decrypted.
If you change it, existing files cannot be decrypted either: key rotation is
not built yet (see [docs/SECURITY.md](docs/SECURITY.md)).

### Trying it from your phone

1. Put your phone and computer on the same Wi-Fi network.
2. Find your computer's local IP address (for example `192.168.1.20`).
3. In `.env`, set `APP_URL=http://192.168.1.20` so links in emails point to it.
4. Run `./vendor/bin/sail npm run build`. The Vite dev server's assets do not load on other devices.
5. Open `http://192.168.1.20` on your phone.

This is plain HTTP on your local network, so only upload synthetic test
documents such as `tests/Fixtures/sample-letter.pdf`.

## Quality checks

```sh
./vendor/bin/sail bin pint --test        # code style
./vendor/bin/sail bin phpstan analyse    # static analysis (level 6)
./vendor/bin/sail bin pest               # tests
```

CI runs all three on every pull request (`.github/workflows/ci.yml`).

## Project layout

| Path | What lives there |
| --- | --- |
| `src/Domain` | Plain-PHP business rules (`Letterbridge\Domain`), with no Laravel imports. See [ADR 0001](docs/adr/0001-plain-php-domain-core.md). |
| `app/Vault` | Envelope encryption for stored files. See [ADR 0002](docs/adr/0002-vault-file-format-and-key-wrapping.md). |
| `app/Uploads` | Upload pipeline: file-type detection, image metadata removal, duplicate detection. |
| `app/Reading` | Reading a stored document: PDF text, page images and OCR, in a private temporary folder. |
| `app/Jobs` | Queued jobs: `ReadDocument`, then `ExtractFields`. |
| `app/Review` | The Helper's review: decrypting proposals and page text, highlighting sources, and confirming a deadline. |
| `app/Obligations` | Marking a deadline done or dismissed. |
| `lang/` | Translations and their review status. See [lang/README.md](lang/README.md). |
| `app/Activity` | Append-only activity log. |
| `app/Policies` | Who may see and change what. Outsiders always get a 404. |
| `docs/` | Progress, threat model, the API guide and architecture decision records. |

## Data

All sample letters, seeds and test fixtures are synthetic. See
[tests/Fixtures/README.md](tests/Fixtures/README.md).

# Security and threat model

_First written at the end of Phase 1, updated for Phase 2A (reading), 2B (extraction and review), 3A, 3B and 5 (demo data). Update it with every feature that touches data, people or keys._

## What we protect

| Asset | Why it matters |
| --- | --- |
| Uploaded letters | Bills, medical, insurance, school and government letters: names, addresses, account numbers, health details |
| File names | Often describe the letter ("IRS notice.pdf") |
| Text read from letters, and the fields found in it | It is the letter: names, account numbers, amounts, diagnoses |
| Deadlines (obligations) | Who a household owes, how much and when |
| Household membership | Who lives with whom, and who reads mail for whom |
| The vault master key | Unlocks every stored file |
| `APP_KEY` | Signs sessions, invitation and verification links; encrypts `original_name` |
| API tokens | Each one can read a household's deadlines and, if allowed, mark them done |

## Who we defend against

1. **Another Letterbridge user** trying to see or change a household they do not belong to. This is the main threat.
2. **A household Member** trying to do Helper-only things.
3. **Someone with a copy of the disk or a database backup**, but not the server's environment variables.
4. **Someone who gets hold of an invitation or reminder email** that was not meant for them, or who reads mail on its way.
5. **Automated abuse**: password guessing, upload flooding, invitation spam, API flooding.
6. **Someone who gets hold of an API token**, for example from a script left on a shared computer.

Out of scope for now: a fully compromised server (an attacker who can read environment variables and memory can read everything), and a malicious Helper inside their own household.

## Controls in place

### Tenant isolation
- Every household route is nested under `/households/{household}` and authorized by `HouseholdPolicy`, `DocumentPolicy` or `ObligationPolicy`.
- Outsiders always get **404**, never 403, so they cannot learn that a household or document exists.
- `scopeBindings()` makes `{member}`, `{document}` and `{obligation}` resolve only within `{household}`. `DocumentPolicy` and `ObligationPolicy` also check the record's own household, a second layer if scoped binding is ever removed.
- Households, documents and obligations have UUID v7 IDs, so they cannot be guessed by counting.
- `TenantIsolationTest` covers every household route, including the document page and its status fragment, the review page and its confirm action, the reopen page and its action, the deadlines page and its done and dismiss actions, the activity page and the API. Every such route has at least one outsider request in the test's data set, each of which must get 404, and a guard test fails when a route with a `{household}` parameter has none.

### Encryption at rest (envelope encryption)
- Each file gets a random key and is encrypted with libsodium's secretstream (XChaCha20-Poly1305) in authenticated 64 KB chunks.
- The file key is wrapped with `LETTERBRIDGE_VAULT_KEY`, using the document ID as associated data. A wrapped key copied onto another document fails to unwrap.
- A changed byte, a missing final chunk, or appended data all fail decryption.
- Files live in `storage/app/private/vault` (outside `public/`, ignored by Git), with mode 0600.
- Text read from a document is encrypted with that document's own file key (XChaCha20-Poly1305, a fresh nonce each time), not with `APP_KEY` ([ADR 0005](adr/0005-encrypt-extracted-text-with-the-file-key.md)). The document ID and the text's purpose (such as `page:1`) are associated data, so text moved to another page or document fails to decrypt.
- `original_name` is encrypted with Laravel's `encrypted` cast (AES-256-CBC with HMAC, keyed by `APP_KEY`).
- Files are decrypted in two places only: `DocumentDownloadController`, after authorization, streamed with `Content-Disposition: attachment`, `Cache-Control: no-store` and `X-Content-Type-Options: nosniff`; and the `ReadDocument` queue job, into a private temporary folder (see Reading).
- If a download cannot be decrypted before streaming starts (a wrong or swapped key, or a damaged header), the person sees a plain-language page with status 500 and no details. The log gets only the document ID and the exception's class, and no download is recorded in the activity log.
- Extracted field values and the Helper's corrections are encrypted the same way, with purposes `field:{name}` and `correction:{name}`. A correction's associated data does not name its round of review ([ADR 0007](adr/0007-review-rounds.md)): someone who can write to the database could swap corrections between rounds of the same letter, but not between fields or letters.
- Page text and field values are never decrypted automatically by a model. They are decrypted in three places only: the `ExtractFields` job (page text, to find fields), `LoadReview` for the review page, and `ConfirmReview` (to compare the Helper's values with the proposals). The review routes are authorized before either runs.

### Uploads
- The type is detected from the file's content with finfo (PDF, JPEG, PNG). Extensions and browser Content-Type headers are ignored.
- 10 MB limit in validation; PHP's own limits in Sail are 11 MB per file and 12 MB per request.
- Images over 50 megapixels are refused before decoding, so a small file cannot exhaust memory.
- Images are scaled down to at most 3,300 pixels on their longer side before rotating, so the rotated copy is small ([ADR 0004](adr/0004-scale-down-stored-images.md)). PHP's `memory_limit` is 384M in Sail.
- Photos are re-encoded with GD, which removes GPS, camera and every other metadata block, after the EXIF rotation is applied.
- Duplicate detection by SHA-256 within a household, backed by a unique index.

### Reading (Phase 2A)
- Uploads are read by the `ReadDocument` job in the queue worker, never during the web request.
- The tools (pdfinfo, pdftotext, pdftoppm, tesseract) run through Laravel's `Process` with argument arrays, so no shell is involved and a file path cannot become an option or a command. Each has a time limit (15 to 90 seconds), and the whole job stops after 5 minutes.
- The document is decrypted into `storage/app/private/tmp/{uuid}`, a folder with mode 0700. The decrypted file is set to 0600 before any plaintext is written. Page images are deleted as soon as they are read, and the whole folder in a `finally` block, on success or failure.
- PDFs over 10 pages are refused after `pdfinfo` and before any reading. Page images are drawn to fit 3,300 pixels (`pdftoppm -scale-to`), so a PDF with a huge page size cannot produce a huge image.
- Error messages from reading name only the tool and its exit code. Tool output, which can contain the letter, never goes into exceptions or logs.
- Status changes are conditional updates (`Document::transitionTo()`), checked against the domain's allowed transitions, so retries and duplicate jobs cannot move a document backwards. The job is unique per document.
- The status fragment polled by the page uses the same policy as the page: any member of the household, 404 for everyone else. The page title is a generic "Letter", because titles end up in browser history.
- Only Helpers may retry a letter that failed on our side (Members get 403, outsiders 404). Retries share the upload limit of 30 per hour, and each one is logged as `document.read_retried` with only the previous reason code.
- htmx runs with `allowEval` and `allowScriptTags` off, since no page needs JavaScript in attributes or swapped fragments.

### Review and deadlines (Phase 2B)
- Only Helpers may open the review page and confirm (Members get 403, outsiders 404). Any member may mark a deadline done; only Helpers may dismiss one (decision D7), with the same 403 and 404 rule.
- The review page shows the letter's own text, which an attacker can control by mailing a letter. Every piece of it is escaped: `HighlightedText` passes each segment through `e()` and adds only its own `<mark>` and `<span>` tags, and form values go through Blade's `{{ }}`. A test puts `<script>` and `<b>` in a letter and checks that only escaped text reaches the page.
- Confirming happens in one transaction that locks the document row and requires "needs review": field statuses, the sender, the deadline, the status change and the activity entry are saved together or not at all.
- Done and dismiss are conditional updates (`where status = open`), so two people pressing buttons at once cannot both change a deadline.
- The review page title is a generic "Check this letter".
- Only Helpers may reopen a confirmed letter (Members get 403, outsiders 404). Reopening locks the document row, requires "confirmed", and dismisses the open deadline in the same transaction, so a letter never has two open deadlines. Earlier rounds of review are kept, not overwritten. `document.reopened` holds only the round number and whether a deadline was dismissed.

### What is stored unencrypted (decision D8)
Everything read from a letter is encrypted with the document's file key: page text, the extracted field values and the Helper's corrections. Obligations keep these fields unencrypted, because the database must sort and filter by them, and the reminders in Phase 3 must find due items without decrypting every letter:

| Field | Why it is unencrypted |
| --- | --- |
| `obligations.due_at` (a UTC time) | Sorting the list and finding reminders that are due |
| `obligations.amount_cents` | Showing and totalling amounts in lists without decrypting each letter |
| The counterparty's name (`counterparties.name`) | Grouping a household's letters by sender, and showing the list |
| `obligations.account_last4` | Telling two accounts with the same company apart. Only the last 4 characters; the full account reference stays encrypted |

The rest of an obligation row holds no letter content: IDs, the document type (bill, insurance…), the status (open, done, dismissed), who changed it, and timestamps.

**A counterparty name can itself be sensitive.** "Riverside Oncology Clinic", a debt collector or an immigration lawyer reveals a lot on its own. Someone with a copy of the database (threat 3) can read these names and amounts, but not the letters. If that is not acceptable later, the name could be encrypted with a household key and lists sorted in PHP.

Also unencrypted, and revealing only how much text there is: `document_texts.word_count`, `documents.page_count`, and how each page was read (PDF text or OCR).

`extracted_fields` stores, unencrypted, each field's name, confidence, review status and source position (page and byte offsets). The offsets reveal where in the letter a value was found, not the value.

### Accounts and invitations
- Passwords need at least 12 characters and are hashed with bcrypt.
- Email verification is required before any app page.
- Login is throttled to 5 attempts per minute per email and IP pair.
- Invitation links are signed with `APP_KEY`, expire with the invitation (7 days), work once (`accepted_at`, row locked while accepting), and only for a verified account with the invited email address.
- The invite form never reveals whether an email address belongs to another household.
- The invitation email is sent from the queue. The queued job holds the invitation's ID and the recipient's address, not the email's content. When sending fails for good, the log gets only the invitation ID and the exception's class.

### Reminders (Phase 3B)
- A reminder email holds only the kind of letter (bill, insurance…), the due date, the household's name and a link to the deadlines page (D17). Never the sender, the amount, the account or any text from the letter, because email passes through providers we do not control. A test checks this.
- The link leads to a page behind login and household membership, so a forwarded or intercepted reminder shows nothing more.
- The queued job holds only the `reminder_deliveries` ID; the address is read from the database when sending. A failed reminder therefore leaves no address in `failed_jobs`, and its log entry holds only the delivery ID and the exception's class.
- Each reminder is claimed once (unique index), and everything is checked again when sending, so a deadline marked done, dismissed or reopened, or a member whose reminders were turned off, gets no reminder.
- A Helper can turn a member's reminders off; the change goes into `member.updated` with the member's other settings.

### Summaries (Phase 3B)
- The summary on a letter's page uses only the confirmed deadline's unencrypted fields (type, sender, amount, due date, status) and fixed translated sentences. It decrypts nothing and never shows letter text.
- The sender's name comes from a letter, so an attacker can choose it. The summary is output through Blade's `{{ }}`, and a test checks that HTML in a sender's name arrives escaped.

### Activity page (Phase 3B)
- Only Helpers may see a household's activity (Members get 403, outsiders 404), and the query is limited to that household's rows. Isolation tests cover both.
- It shows who did what and when, never the IP address (D25), the metadata values, file names or letter content. Links appear only for records that still exist in the same household.
- Names are people's own choice, so they are escaped like any other text; a test checks this.

### API and tokens (Phase 3B)
- Tokens are Sanctum personal access tokens, stored as SHA-256 hashes. The secret is shown once, in the response that creates it (`Cache-Control: no-store`), and never stored in the session.
- The API accepts tokens only: `sanctum.guard` is `[]`, so a browser session cannot call it, and no CSRF protection is needed there.
- Each token has `obligations:read` and/or `obligations:write`, expires after 90 days, and can be revoked. Abilities are checked first, then the same policies as the web pages, with `scopeBindings()` on nested IDs. Outsiders get 404, and every API 404 has the same body as a missing record, so IDs cannot be probed. Tests cover each route.
- Scope is deadlines and letter statuses only (D23): no letter text, field values, file names or uploads. A test checks the full list of API routes.
- Creating and revoking tokens are logged with the abilities only, never the token's name or secret. Done and dismiss through the API are logged like web actions, marked `"via": "api"`, and the activity page says so.
- 60 requests a minute per token. Expired tokens are deleted daily, a day after they expire.

### Demo data (Phase 5)
- `DemoSeeder` creates two accounts with a published password (`letterbridge-demo`), for trying Letterbridge on your own machine. It throws before creating anything when `APP_ENV=production`, even with `--force`, and a test checks this.
- Every person, company, address and account number in it is fictional. Its letters go through the real upload, vault and reading code, so they are encrypted like any other.

### Abuse limits
- Uploads: 30 per user per hour. Invitations: 20 per user per hour. API: 60 requests per token per minute.
- Reading: 10 pages per document, a time limit per tool and per job, and one job per document.

### Logging
- `activity_log` is append-only, in two layers ([ADR 0010](adr/0010-append-only-log-enforced-in-mysql.md)). In the application, model events refuse update and delete, and a custom query builder refuses bulk changes and `truncate()`. In MySQL, `BEFORE UPDATE` and `BEFORE DELETE` triggers refuse every change to a row, so raw `DB::table('activity_log')` queries and the `mysql` client are refused too.
- Triggers do not fire for `TRUNCATE TABLE`, so no trigger can stop it. `TRUNCATE` needs the `DROP` privilege, so in production give the app's database user only `SELECT`, `INSERT`, `UPDATE` and `DELETE` (no `DROP`, `ALTER` or `TRIGGER`), and run migrations as a separate user. With binary logging on, creating the triggers needs the `SUPER` privilege or `log_bin_trust_function_creators=1` (MySQL error 1419); Sail sets the second in `compose.yaml`.
- Entries are written in the same transaction as the change they record.
- Metadata holds only IDs, roles, MIME types and sizes, counts, reason codes, a review round number and a token's abilities, plus a member's language, time zone and reminder setting when their settings change, and `"via": "api"` for actions taken with an API token. Tests check that email addresses and file names never reach it.
- No document content, file names or extracted values are written to application logs.
- The `document.read` activity entry holds only page, OCR-page and word counts; `document.read_failed` holds only the reason code; `document.extracted` holds how many fields were found and flagged; `document.confirmed` holds how many were corrected and the obligation ID; `obligation.done` and `obligation.dismissed` hold nothing beyond who and which.
- When reading fails for good, the log gets only the document ID and the exception's class. Tests check that no page text reaches the log, on success or failure.
- A failed database query is logged with the exception class, the SQLSTATE code, MySQL's error number and the table or constraint name only, never the SQL statement, its values or MySQL's own message (which repeats values, such as a duplicated email address). `QueryFailureContext` builds that entry, and a reporting rule in `bootstrap/app.php` replaces Laravel's default report. The MySQL connection also masks values in exception messages (`mask_bindings_in_exception_messages`), so they do not appear on error pages either.

## Known limitations

| Limitation | Effect | Plan |
| --- | --- | --- |
| No master-key rotation | A leaked vault key means re-encrypting everything by hand | Re-wrap file keys under a new key (the `v1:` prefix allows versioning). See Later in PROGRESS.md. |
| Damage in the middle of a file is found during streaming | Chunks before the damage have already been sent, then the download stops with an error. Wrong or swapped keys and damaged headers are caught before streaming starts. | Accept: earlier chunks are still authentic. |
| A trigger cannot stop `TRUNCATE TABLE activity_log` | A database user with the `DROP` privilege can empty the history; updates and deletes are refused by the triggers | The app's own `truncate()` throws. In production, the app's database user should not have `DROP` (see Logging). |
| MySQL's own error message still contains values | It is no longer logged, but code that catches a `QueryException` and logs `getMessage()` itself would write it | Log `QueryFailureContext::from($e)` instead, never the message |
| A killed queue worker leaves its reading folder behind | The decrypted document and page images stay on disk (mode 0700 folder) until cleaned up | `reading:prune-workspaces` removes folders older than an hour. It runs hourly: in Sail, the `scheduler` container runs `schedule:work`; production needs `schedule:run` from cron. |
| The reading tools parse untrusted files | A bug in Poppler or Tesseract could be exploited by a crafted PDF or image | Argument arrays, time limits, the page limit, image size limits, and running as the unprivileged `sail` user in the container. Later: run the tools in a separate, more restricted container. |
| A queued email that fails for good stays in `failed_jobs` with the recipient's address in its payload | Someone with a database copy can read the addresses of emails that could not be sent in the last 7 days | Failed jobs are pruned daily after 7 days (`queue:prune-failed --hours=168`); `queue:forget` removes one sooner |
| `failed_jobs` stores the exception message and stack trace of a job that failed for good | Our own messages contain no data, and PHP leaves function arguments out of stack traces when `zend.exception_ignore_args` is on (it is on in Sail) | Keep `zend.exception_ignore_args=On` in production, and never put data in exception messages |
| Cleaned images exist briefly as plaintext in the system temp folder | A process on the same machine could read them during upload | Deleted in a `finally` block straight after encryption. PHP's own upload temp file is removed at the end of the request. If the process is killed (for example for running out of memory), `finally` does not run and the file stays until the temp folder is cleaned. |
| Image decoding memory is outside `memory_limit` in Sail | GD here uses the system libgd, so its memory is neither limited nor reported by PHP. Measured peak for one upload: up to 277 MB at the 50 MP cap. Many uploads at once could exhaust the container's memory. | Scale down before rotating (ADR 0004), the 50 MP cap, and 30 uploads per user per hour. Size hosting for about 300 MB per upload request. |
| Stored images are scaled down to 3,300 pixels | The original resolution is not kept | Accepted: about 300 DPI on a letter page is enough for OCR (ADR 0004). |
| PDF metadata (author, creator) is kept | PDFs may reveal who made them | Later |
| SHA-256 of each upload is stored in plain text | Someone with the database could confirm whether a *known* file was uploaded | Accept for now. A keyed hash (HMAC) would close it. |
| `APP_KEY` protects file names and signed links | A leaked `APP_KEY` exposes file names and allows forged links | Standard Laravel practice. Rotate with `APP_PREVIOUS_KEYS`. |
| Demo accounts with a published password | Anyone who runs the demo seeder on a reachable server gives away two logins | The seeder refuses to run when `APP_ENV=production`. Do not run it on a shared or public machine. |
| No two-factor authentication | A stolen password gives full access to the household | Later (Fortify supports 2FA and passkeys) |
| Phone testing over plain HTTP on a local network | Traffic can be read on that Wi-Fi | Use synthetic documents only. Production must use HTTPS. |
| Rule-based extraction can propose a wrong value with high confidence | A Helper who trusts the flags might confirm a wrong amount or date | Every value needs a Helper's confirmation, the source is highlighted, and corrections are recorded. Accuracy on real letters is unknown (PROGRESS.md). |
| Counterparty names are matched exactly | A typo creates a second sender; two different senders with the same name share a row within a household | Accept; a household can only see its own senders |
| Reminder emails show the household's name and a letter's type and due date | The mail provider, or someone reading the member's inbox, learns that the household has, say, a medical letter due on a given day | Kept to that minimum (D17); members who do not want emails can have them turned off |
| A leaked token works until it expires or is revoked | Its holder can read the household's deadlines (sender, amount, last 4 of the account) and, with `obligations:write`, mark them done | 90-day expiry, read-only by default on the form, "last used" shown, revoking in one click. No IP restriction. |
| Removing a member does not delete their tokens | The tokens can no longer reach any household (every route checks membership), but stay listed for that person until they expire | Accept; they are deleted after expiry |
| Domain exceptions carry English messages that are translated with `__()` | If a message ever included data, it could leak into the interface | Messages are fixed strings with no data. |

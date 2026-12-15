# Security and threat model

_First draft, written at the end of Phase 1. Update it with every feature that touches data, people or keys._

## What we protect

| Asset | Why it matters |
| --- | --- |
| Uploaded letters | Bills, medical, insurance, school and government letters: names, addresses, account numbers, health details |
| File names | Often describe the letter ("IRS notice.pdf") |
| Household membership | Who lives with whom, and who reads mail for whom |
| The vault master key | Unlocks every stored file |
| `APP_KEY` | Signs sessions, invitation and verification links; encrypts `original_name` |

## Who we defend against

1. **Another Letterbridge user** trying to see or change a household they do not belong to. This is the main threat.
2. **A household Member** trying to do Helper-only things.
3. **Someone with a copy of the disk or a database backup**, but not the server's environment variables.
4. **Someone who gets hold of an invitation email** that was not meant for them.
5. **Automated abuse**: password guessing, upload flooding, invitation spam.

Out of scope for now: a fully compromised server (an attacker who can read environment variables and memory can read everything), and a malicious Helper inside their own household.

## Controls in place

### Tenant isolation
- Every household route is nested under `/households/{household}` and authorized by `HouseholdPolicy` or `DocumentPolicy`.
- Outsiders always get **404**, never 403, so they cannot learn that a household or document exists.
- `scopeBindings()` makes `{member}` and `{document}` resolve only within `{household}`. `DocumentPolicy` also checks the document's own household, a second layer if scoped binding is ever removed.
- Households and documents have UUID v7 IDs, so they cannot be guessed by counting.
- `TenantIsolationTest` covers every household route, and a guard test fails when a new household route is added without isolation tests.

### Encryption at rest (envelope encryption)
- Each file gets a random key and is encrypted with libsodium's secretstream (XChaCha20-Poly1305) in authenticated 64 KB chunks.
- The file key is wrapped with `LETTERBRIDGE_VAULT_KEY`, using the document ID as associated data. A wrapped key copied onto another document fails to unwrap.
- A changed byte, a missing final chunk, or appended data all fail decryption.
- Files live in `storage/app/private/vault` (outside `public/`, ignored by Git), with mode 0600.
- Text read from a document is encrypted with that document's own file key (XChaCha20-Poly1305, a fresh nonce each time), not with `APP_KEY` ([ADR 0005](adr/0005-encrypt-extracted-text-with-the-file-key.md)). The document ID and the text's purpose (such as `page:1`) are associated data, so text moved to another page or document fails to decrypt.
- `original_name` is encrypted with Laravel's `encrypted` cast (AES-256-CBC with HMAC, keyed by `APP_KEY`).
- Files are decrypted only in `DocumentDownloadController`, after authorization, and streamed with `Content-Disposition: attachment`, `Cache-Control: no-store` and `X-Content-Type-Options: nosniff`.

### Uploads
- The type is detected from the file's content with finfo (PDF, JPEG, PNG). Extensions and browser Content-Type headers are ignored.
- 10 MB limit in validation; PHP's own limits in Sail are 11 MB per file and 12 MB per request.
- Images over 50 megapixels are refused before decoding, so a small file cannot exhaust memory.
- Images are scaled down to at most 3,300 pixels on their longer side before rotating, so the rotated copy is small ([ADR 0004](adr/0004-scale-down-stored-images.md)). PHP's `memory_limit` is 384M in Sail.
- Photos are re-encoded with GD, which removes GPS, camera and every other metadata block, after the EXIF rotation is applied.
- Duplicate detection by SHA-256 within a household, backed by a unique index.

### Accounts and invitations
- Passwords need at least 12 characters and are hashed with bcrypt.
- Email verification is required before any app page.
- Login is throttled to 5 attempts per minute per email and IP pair.
- Invitation links are signed with `APP_KEY`, expire with the invitation (7 days), work once (`accepted_at`, row locked while accepting), and only for a verified account with the invited email address.
- The invite form never reveals whether an email address belongs to another household.

### Abuse limits
- Uploads: 30 per user per hour. Invitations: 20 per user per hour.

### Logging
- `activity_log` is append-only. Model events refuse update and delete, and a custom query builder refuses bulk changes.
- Entries are written in the same transaction as the change they record.
- Metadata holds only IDs, roles, MIME types and sizes, plus a member's language and time zone when their settings change. Tests check that email addresses and file names never reach it.
- No document content, file names or extracted values are written to application logs.
- A failed database query is logged with the exception class, the SQLSTATE code, MySQL's error number and the table or constraint name only, never the SQL statement, its values or MySQL's own message (which repeats values, such as a duplicated email address). `QueryFailureContext` builds that entry, and a reporting rule in `bootstrap/app.php` replaces Laravel's default report. The MySQL connection also masks values in exception messages (`mask_bindings_in_exception_messages`), so they do not appear on error pages either.

## Known limitations

| Limitation | Effect | Plan |
| --- | --- | --- |
| No master-key rotation | A leaked vault key means re-encrypting everything by hand | Re-wrap file keys under a new key (the `v1:` prefix allows versioning). See Later in PROGRESS.md. |
| Damage in the middle of a file is found during streaming | Chunks before the damage have already been sent, then the download stops with an error. Wrong or swapped keys and damaged headers are caught before streaming starts. | Accept: earlier chunks are still authentic. |
| Raw `DB::table('activity_log')` queries, `ActivityLog::truncate()` and `ActivityLog::query()->toBase()->update()` can change the log | Developer error could rewrite or empty the history | MySQL trigger refusing UPDATE and DELETE, plus removing the `DROP` privilege, because triggers do not fire for `TRUNCATE` (Later) |
| MySQL's own error message still contains values | It is no longer logged, but code that catches a `QueryException` and logs `getMessage()` itself would write it | Log `QueryFailureContext::from($e)` instead, never the message |
| Cleaned images exist briefly as plaintext in the system temp folder | A process on the same machine could read them during upload | Deleted in a `finally` block straight after encryption. PHP's own upload temp file is removed at the end of the request. If the process is killed (for example for running out of memory), `finally` does not run and the file stays until the temp folder is cleaned. |
| Image decoding memory is outside `memory_limit` in Sail | GD here uses the system libgd, so its memory is neither limited nor reported by PHP. Measured peak for one upload: up to 277 MB at the 50 MP cap. Many uploads at once could exhaust the container's memory. | Scale down before rotating (ADR 0004), the 50 MP cap, and 30 uploads per user per hour. Size hosting for about 300 MB per upload request. |
| Stored images are scaled down to 3,300 pixels | The original resolution is not kept | Accepted: about 300 DPI on a letter page is enough for OCR (ADR 0004). |
| PDF metadata (author, creator) is kept | PDFs may reveal who made them | Later |
| SHA-256 of each upload is stored in plain text | Someone with the database could confirm whether a *known* file was uploaded | Accept for now. A keyed hash (HMAC) would close it. |
| `APP_KEY` protects file names and signed links | A leaked `APP_KEY` exposes file names and allows forged links | Standard Laravel practice. Rotate with `APP_PREVIOUS_KEYS`. |
| No two-factor authentication | A stolen password gives full access to the household | Later (Fortify supports 2FA and passkeys) |
| Phone testing over plain HTTP on a local network | Traffic can be read on that Wi-Fi | Use synthetic documents only. Production must use HTTPS. |
| Domain exceptions carry English messages that are translated with `__()` | If a message ever included data, it could leak into the interface | Messages are fixed strings with no data. |

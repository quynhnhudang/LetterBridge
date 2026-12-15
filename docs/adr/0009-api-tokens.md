# ADR 0009: A read-mostly API with personal access tokens

**Status:** Accepted, Phase 3B (decisions D22–D24)

## Context
The Phase 3 plan (C7) adds an API so a household's deadlines can be used from other tools, such as a phone shortcut or a script. It must not widen what an outsider can reach, and a leaked token must do as little harm as possible.

## Decision
- Laravel Sanctum personal access tokens, installed with `php artisan install:api` (D22). `config/sanctum.php` sets `guard` to `[]`: the API accepts tokens only, never the browser session, so no page can call it with a person's cookies.
- Two abilities, `obligations:read` and `obligations:write`, checked by Sanctum's `abilities` middleware before the same policies the web pages use (D24). Any member creates tokens for themselves; each is shown once, expires after 90 days (per token and in the config), and can be revoked. Creating and revoking go into the activity log without the name or secret.
- Scope (D23): deadlines (list, view, done, dismiss) and a letter's status. No letter text, field values, file names or uploads.
- Every API 404 has the same body, so a missing record and another household's record cannot be told apart. 60 requests a minute per token.

## Consequences
- The token page shows the secret in the response that creates it (with `Cache-Control: no-store`), never through the session, which is stored unencrypted. Reloading that page asks to send the form again and would create a second token.
- Tokens are stored as SHA-256 hashes; Sanctum checks them. A removed member's tokens keep working only for `GET /households`, which then returns nothing.
- Actions through the API are logged like web actions, marked `"via": "api"`, so the activity page can say "(through the API)".

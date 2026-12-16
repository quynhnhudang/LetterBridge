# ADR 0010: The append-only activity log is enforced in MySQL too

**Status:** Accepted, Phase 6 (remediation item a, decision A1)

## Context
The activity log was append-only only inside the application: model events refused update and delete, and `AppendOnlyBuilder` refused bulk changes. The Phase 1 review found three ways around it: raw `DB::table('activity_log')` queries, `ActivityLog::truncate()`, and `ActivityLog::query()->toBase()->update()`. A history that code can rewrite by mistake is not a reliable record.

## Decision
- `AppendOnlyBuilder::truncate()` throws `ActivityLogIsAppendOnly`, like its other refusals.
- A migration adds two MySQL triggers, `BEFORE UPDATE` and `BEFORE DELETE` on `activity_log`, that `SIGNAL SQLSTATE '45000'`. Every change to a row is refused, whichever code or client sends it.
- With binary logging on, MySQL refuses to create a trigger for a user without the `SUPER` privilege (error 1419) unless `log_bin_trust_function_creators=1`. Sail's `mysql` service sets that in `compose.yaml` and keeps binary logging on, as MySQL 8.4 does by default. CI connects as root, which has the privilege (checked in Sail's MySQL, not yet in CI).

## Consequences
- Triggers do not fire for `TRUNCATE TABLE`, so no trigger can stop it. `TRUNCATE` needs the `DROP` privilege, so in production the app's database user should not have `DROP` (or `ALTER` and `TRIGGER`), and migrations should run as a separate user. See [SECURITY.md](../SECURITY.md).
- Production needs the same server setting, or a migration user with the privilege to create triggers.
- A future retention policy (D25) cannot delete old entries while the triggers exist. It will need its own decision, for example a migration that changes the triggers.
- Tests check each path: `truncate()`, a raw update, a raw delete and `toBase()->update()` all fail, and after the raw update and delete the row is as it was.

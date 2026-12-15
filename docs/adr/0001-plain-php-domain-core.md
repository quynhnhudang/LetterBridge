# ADR 0001: A plain-PHP domain core

**Status:** Accepted, Phase 1

## Context
Letterbridge's important rules (who may manage a household, how money and due dates work, which status changes are allowed, what an extractor may propose) must be correct and easy to test. Laravel code (controllers, models, jobs) is harder to test in isolation, and mixing business rules into it makes them hard to find and explain.

## Decision
Business rules live in `src/Domain` under the `Letterbridge\Domain` namespace, as plain PHP: enums, value objects, rule classes and exceptions, with no Laravel imports. Laravel code calls into the domain, never the other way round. Classes are `final` and use strict types. A Pest architecture test (`tests/Unit/ArchitectureTest.php`) fails if the domain imports `Illuminate`, `Laravel` or `App`.

## Consequences
- Domain tests run as plain PHP in milliseconds, with no database.
- The rules can be read and explained without knowing Laravel.
- Some mapping code is needed at the edges (for example, Eloquent casts the stored strings to domain enums).
- Persistence, HTTP and file I/O stay in `app/`. The vault lives in `app/Vault`: it is plain PHP too, but it does I/O rather than express business rules.

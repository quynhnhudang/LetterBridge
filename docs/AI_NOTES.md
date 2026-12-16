# AI notes

This is a record of how I used AI to build Letterbridge. My commits carry no AI attribution, so the git history alone does not show which parts an AI wrote. This file does.

## Tools

- **Claude in the claude.ai app.** I used it to come up with and design the project, to write the project brief and the prompts for each phase, to build Phase 1, and to plan and review every later phase.
- **Claude Code**, from the fixes after the Phase 1 review through Phase 6.

## What the AI did

- Planned each phase from my brief, and listed the decisions it needed from me before starting.
- Wrote the code, the tests and the docs, in small steps, running Pint, PHPStan and Pest after each one and reporting the results.
- Took the screenshots and recorded the demo GIF, with scripts kept outside the repository.
- Drafted this file and the README's "Why I built it" section from my answers.

## What I did

- Chose the project, and set its requirements, phases and rules in the brief, for example: outsiders get a 404, no letter text in the logs, synthetic data only, and ask before adding a package.
- Decided each phase's scope and made the decisions recorded in [PROGRESS.md](PROGRESS.md), such as skipping Phase 4 and enforcing the append-only activity log in MySQL.
- Reviewed the plans and the reports, and ran the hand checks.
- Approved every commit before it was made, one per step, and decided when each push happened.

## How the work was checked

- 647 Pest tests, plus Pint and PHPStan at level 8, after every step and in GitHub Actions on every pull request and push to `main`.
- Guard tests that check the tests themselves: the architecture test, an outsider request for every household route, the translation test, and the tests for linked form errors and hints ([TESTING.md](TESTING.md)).
- Each report had to say which numbers were measured and which were only assumed, and nothing counted as working until it had been run.
- Some things were checked by hand only, such as the real queue worker sending a reminder to Mailpit and the layout at phone width. Not checked yet: a real screen reader, and extraction on real letters.

## Translations

The Vietnamese and Spanish text is machine-translated, and every string is still marked "machine" in `lang/review/`. I have not reviewed the Vietnamese yet. I plan to start with the main pages: upload, review, deadlines and the invitation email.

## What I would do differently

As of now, nothing.

## What I learned

- How a real Laravel app is put together: Form Requests, policies, scoped route binding, queues and the scheduler.
- Envelope encryption with libsodium.
- How to make a reminder impossible to send twice.
- That tests and CI catch mistakes that a confident report does not.

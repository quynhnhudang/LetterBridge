# ADR 0008: Reminders are claimed once, then sent from the queue

**Status:** Accepted, Phase 3B (decisions D15–D18)

## Context
Every member gets an email 7 days and 1 day before each open deadline, at 08:00 in their own time zone (D15, D16). The scheduler may run late, run twice, or be down for a while, and the queue may retry a job. A reminder must never go out twice. It must not arrive days late (D18), and it must not go out for a deadline someone has already marked done.

## Decision
- `reminders:send` runs every 15 minutes. It takes open deadlines due in the next 9 days, works out each member's 08:00 send time (`ReminderSchedule`, in `src/Domain`), and acts only when that time has passed by less than 24 hours.
- It *claims* each reminder by inserting a `reminder_deliveries` row. A unique index on (obligation, member, kind) means a second insert, from a second run or a second scheduler, finds the row and stops. The claim and the queued job are saved in one transaction (both are rows in the same database while the queue is the database queue).
- The job `SendReminder` holds only the delivery's ID. Before sending, it checks everything again: not sent yet, deadline still open, reminders still on, still less than 24 hours late. It then sets `sent_at`.
- The email holds only the kind of letter, the due date, the household's name and a link (D17), in the member's language, with the machine-translation note when that language is unreviewed (D19).

## Consequences
- A reminder whose time passed more than 24 hours ago is skipped, not sent late.
- Done, dismissed or reopened deadlines stop their reminders, even after they were queued.
- If sending fails three times, the delivery stays claimed with no `sent_at`, so that reminder is not tried again. The log gets the delivery ID and the exception class only.
- A deadline confirmed, or a member who joins, more than a day after a reminder's send time does not get that reminder; the next one still comes.
- If the queue moves to Redis or SQS, claim and job are no longer in one transaction: dispatch after commit then, accepting that a crash between the two loses a reminder.

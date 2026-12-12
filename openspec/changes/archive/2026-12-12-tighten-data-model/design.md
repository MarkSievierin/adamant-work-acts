# Design

## Context
This change follows the review of `add-data-model` and corrects some of its decisions. The business services do not exist yet.

## Goals / Non-Goals

**Goals:**
- Rules about corrections and changed messages are agreed before the services are written.
- The tests fail when a constraint is removed or becomes too strict.

**Non-Goals:**
- The services that confirm volume and import messages.

## Decisions

**The next act number is `MAX(number) + 1`, and the counter is removed.** The earlier design justified the counter by simultaneous requests. That was wrong: acts are created under the lock of the `estimate` row, so two requests cannot read the same maximum. Cancelled acts stay in the table, so their numbers are not reused. The unique index remains as a safeguard.

**Confirming a correction keeps the link to the original proposal.** The new `confirmed_work` row refers to the proposal from m05, not from m11. The existing partial unique index then prevents both quantities from being active at once.

**A change of confirmed volume needs two flushes in one transaction.** Doctrine runs inserts before updates, so a single flush would break the unique index on active rows. The revocation is flushed first.

**The decision of the engineer, not the kind of the proposal, selects the table.** A question can become confirmed volume or an extra work. The service will allow only one of them.

## Risks / Trade-offs
- [A different object name in the estimate file adds a second estimate] → Acceptable for one object. The name is not edited after the first start.
- [Two containers that start at once on an empty database: the second one fails in the migration] → The data stays correct, and the MVP runs one container.

# Design

## Context
The tables and constraints exist. Sums over several rows cannot be a constraint, so the use cases check them under a lock.

## Goals / Non-Goals

**Goals:**
- Each rule is in one place, and the API only translates its errors.

**Non-Goals:**
- Endpoints, the screen and composing acts. Tests put acts into the database directly.

## Decisions

**Every use case has the same order:** begin a transaction, lock `estimate`, read, check, write. `EstimateTransaction` does the first two steps. It also clears the entity manager before the lock, because Doctrine does not update entities that were loaded earlier, for example a line with an old price. Use cases therefore accept ids, not entities.

**Available volume is calculated by one query.** It returns planned, confirmed, in acts and available for each line. The checks and the future screen use the same numbers.

**All changes of volume go through `VolumeBook`.** It is the only class that writes `confirmed_work`, and it checks the excess and the acts there. The use cases decide only what to write.

**The engineer, not the kind of a proposal, decides what it becomes.** Any pending proposal can be counted as volume with a line and a quantity, so "not a duplicate" needs no separate rule. Agreeing with a duplicate is a separate use case.

**The engineer acknowledges the exact total excess.** If 25 m are over the estimate and the request says 20, the server refuses and reports 25. So the engineer cannot agree to a number that has changed since the screen was loaded.

**A change revokes the old row and adds a new one.** The revocation is flushed first because of the unique index on active rows.

**A correction writes to the original proposal.** If the original was rejected, it writes to itself. A correction of another correction is refused, and the engineer changes the confirmed quantity directly.

**A confirmed correction is not rejected separately.** Its quantity already belongs to the original, so the engineer changes or rejects the original.

**Broken rules are exceptions of one family with a code and data.** The API will turn them into 409 with a text for the engineer.

**Time comes from `ClockInterface`.** Tests can set it.

## Risks / Trade-offs
- [One lock for the whole object makes operations wait for each other] → There is one engineer, and each operation takes milliseconds.
- [A wrong click on "reject" cannot be undone] → The engineer adds the volume by hand, with the same message as the source.
- [An accepted extra work cannot be withdrawn] → It never gets into an act. The note can explain a mistake.

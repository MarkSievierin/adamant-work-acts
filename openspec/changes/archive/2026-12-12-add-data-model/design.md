# Design

## Context
The specs require rules that hold on the server. Some concern one row, others need sums over many rows. PostgreSQL can enforce only the first kind declaratively.

## Goals / Non-Goals

**Goals:**
- Rules of one row and uniqueness hold even when the code has a bug.
- Money and quantities stay exact from the database to PHP.

**Non-Goals:**
- Available volume, excess over the estimate and act transitions. The next change adds them in services under the lock of the `estimate` row.

## Decisions

**Enum columns are `varchar` with a `CHECK`, not PostgreSQL enum types.** Values of a native enum cannot be removed, and Doctrine migrations support it poorly. A test compares each `CHECK` with its PHP enum.

**Numbers are `numeric` in the database and `BcMath\Number` in PHP.** A `float` loses kopecks, and a plain string can be turned into a `float` by an ordinary `*`.

**The migration is written by hand.** Doctrine does not generate `CHECK` constraints, and its output is hard to review. `doctrine:schema:validate` in the test command catches a mismatch.

**The act repeats the name, unit, price and VAT rate.** It is a document that the customer has seen, so later changes of the estimate must not reach it.

**Confirmed volume has a partial unique index on active rows.** A change revokes the old row and adds a new one. This keeps the history and still allows only one active confirmation for a proposal.

**The raw response of the model is `text`, not `jsonb`.** A response that is not JSON must be stored as well.

**The next act number is a counter in `estimate`.** `MAX(number) + 1` gives the same number to two simultaneous requests.

**One object has one estimate.** A unique index on the object name enforces it, and it also makes the load on start safe to repeat. The task excludes versions of the estimate. If they are needed later, the index will cover the object together with the version.

## Risks / Trade-offs
- [The database does not check that a line of an act belongs to the same estimate] → The MVP has one estimate. The act service will check it.
- [One proposal could have both confirmed volume and an extra work] → The confirmation service will choose by the kind of the proposal.
- [The estimate file is a part of the image, and later edits of the file are ignored] → Acceptable for one object. Versions of the estimate are out of scope.
- [The price has no history] → Every act keeps its own price. The history is out of scope.

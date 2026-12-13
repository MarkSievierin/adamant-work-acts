# Design

## Context
`confirm-volume` provides the lock, the volume query and the rule errors.

## Goals / Non-Goals

**Goals:**
- The calculation of an act is in one class and is checked against the example of the customer.

**Non-Goals:**
- Editing of drafts, printing, payments.

## Decisions

**`Act` calculates its own amounts.** It is created together with all lines, so an act with wrong or missing totals cannot exist. The database repeats the check.

**Rounding is half up, once per line and once for VAT.** The task says "round to kopecks" without the mode. Half up is the usual rule, and PostgreSQL rounds in the same way.

**The transitions are in `ActStatus`.** One method lists them, so a new rule changes one place.

**`line_no` of an act line is its position in the act, from 1, as in the example of the customer.** The link to the estimate line is kept separately.

**The number is `COALESCE(MAX(number), 0) + 1` under the lock of the estimate.**

**The test of simultaneous acts uses two real processes.** Both wait for the same lock and are released together. Two connections inside one PHP process cannot wait at the same time, so they would not prove anything.

## Risks / Trade-offs
- [A double click creates two drafts when the first one took only a part] → No volume is billed twice, and the extra draft can be cancelled. The screen disables the button while the request runs.
- [The isolation level must stay READ COMMITTED] → With REPEATABLE READ a waiting transaction would fail or read old sums. It is the default, and the test of simultaneous acts would show a change.
- [The concurrency test commits data] → It cleans up after itself and does not use the common rollback.

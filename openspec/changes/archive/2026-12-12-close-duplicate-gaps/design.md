# Design

## Context
A proposal and its corrections form a group with one active volume. Duplicates are outside the group, because the engineer may count one as separate work.

## Goals / Non-Goals

**Goals:**
- No order of decisions doubles or loses volume silently.

**Non-Goals:**
- Chains, such as a duplicate of a duplicate. The system follows one link from a duplicate to the group that it repeats.

## Decisions

**Unclear cases are refused, and the engineer is told what to do.** The alternative is to put duplicates into the group. Then "not a duplicate" has to take a proposal out of the group, which needs a new column. The cases are rare, so a refusal is enough for the MVP.

**A closed duplicate blocks the rejection of the work that it repeats.** Otherwise the order of decisions changes the result: a duplicate of rejected work is not closed, but the work of a closed duplicate could be rejected. The engineer rejects the duplicate first, so nothing is lost by accident. This replaces the earlier behaviour, where the rejection passed.

## Risks / Trade-offs
- [The engineer needs one more action to reject work with a closed duplicate] → The refusal names the message of the duplicate.
- [In a chain of duplicates the work can still be lost or counted twice] → It needs three reports of one work, and the confirmed volume is visible in the estimate.
- [One work can be both an extra work and confirmed volume] → Extra works are not included in acts, so the customer is not billed twice.
- [The system cannot tell a duplicate counted instead of the original from one counted as separate work] → A correction of the original is refused in both cases, and the text covers both.

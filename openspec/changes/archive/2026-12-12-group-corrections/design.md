# Design

## Context
`confirm-volume` wrote a correction to the original proposal, and to itself when the original was rejected. Every further case needed its own rule, and several were missing.

## Goals / Non-Goals

**Goals:**
- The same decisions give the same volume in any order.

**Non-Goals:**
- Corrections of corrections. They are still refused.

## Decisions

**Volume belongs to the proposal that was confirmed last in the group.** This replaces the earlier decision to write a correction to the original. Before adding volume, the system looks for an active row of the original or of any of its corrections and replaces it. Rejecting the original then needs no special case: if a correction holds the volume, it stays.

**The lock protects the group, not an index.** The unique index covers one proposal. Two proposals of a group cannot be confirmed at the same time, because both operations wait for the same estimate.

**`EstimateTransaction` clears memory after an error and refuses to be nested.** Otherwise a later `flush()` could save a status without its volume, and an inner operation would drop the changes of the outer one.

## Risks / Trade-offs
- [Two corrections may belong to different works of one message] → A correction refers to a proposal and not to a message, so the groups are separate.

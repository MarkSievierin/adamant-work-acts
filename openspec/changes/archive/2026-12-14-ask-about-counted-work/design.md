# Design

## Context
`VolumeLedger` already refuses to count a forward and its original silently. The engineer can answer that it is separate work, and the screen knows how to ask this.

## Goals / Non-Goals

**Goals:**
- When a question is involved, 75 m instead of 35 m is possible only as an explicit decision, in any order.

**Non-Goals:**
- A button that replaces 40 m with 35 m. It needs a choice of the corrected work and a link to it, so that later corrections join the same group.
- A check of ordinary work. "150 m more" on a counted line is normal, and a question at every confirmation would teach the engineer to agree without reading.

## Decisions

**Only when a question is involved.** The model uses this kind when a fact is missing, and often the missing fact is which work is meant. A correction of a question belongs to the question.

**The order of messages decides in the other direction.** A question can be only about earlier work. So work from an earlier message is asked about when a question already holds volume on the line, and later work, such as "150 m more", is not.

**The rule is in `VolumeLedger`, next to the rule about forwards**, so it also covers a confirmed question that is moved to another line. A change of the quantity on the same line asks nothing.

**The same consent, `separate_work`.** For the engineer it is one statement: this work is not the one that is already counted. The check of forwards goes first, because it knows more.

**A code of its own, `line_counted`.** The reasons differ, and the text tells the engineer what to do.

## Risks / Trade-offs
- [One more click when a question is really about new work, for example m08 and m19] → Questions are few, and each of them needs attention anyway.
- [A question is about a forward, and the line has other work too] → The refusal names only the copy, and the consent covers both. The engineer has stated that the work is separate.
- [The model returns a correction as ordinary work] → Not covered: the server cannot tell it from new work.

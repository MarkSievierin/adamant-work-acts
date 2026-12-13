# Design

## Context
`chat_import` and `chat_message` exist, with a unique index on estimate, chat and external id. Nothing writes to them yet.

## Goals / Non-Goals

**Goals:**
- Any number of imports of the same messages gives the same data.

**Non-Goals:**
- Extraction, endpoints, the limit of the upload size (the API stage).

## Decisions

**The parser checks the whole file before the database is touched.** It knows the format and the limits of the columns: a wrong value must be a clear refusal, not a database error. It refuses a time without an offset, because the same text would mean another moment on another server.

**The time is cut to seconds in the parser.** The column stores seconds. Otherwise a message with milliseconds would conflict with its own stored copy. Times are compared as moments, so `+02:00` and `Z` can be equal.

**The import runs in `EstimateTransaction`.** Two imports of one file wait for each other, and the second one sees the messages as known. The unique index stays as the last protection.

**A forward is matched by author and sending time within the estimate, and the text must be the same.** Two messages can have the same author and second. A wrong link hides work, while a question costs one click. No match or several matches give a question.

**A linked forward has the status `done` and no proposals.** The link is the visible result. A `duplicate` proposal has to refer to one proposal, but the original has none yet at the time of the import, and later it may have several (m05 has three).

**`chat_message.processed_by` keeps who set the status `done`: `import`, `model` or `engineer`.** The database requires it for `done` and forbids it for other statuses, so a processed message without a source cannot exist. Pending and failed messages have no source, because nobody has processed them. The first source stays: if the engineer adds a missed work to a message processed by the model, the message still says `model`, and the added proposal has no run. This change writes only `import`; `model` and `engineer` are written by the next one.

**The question about a lost original is a `question` proposal without a run.** No run means "not from the model", so the comment in `Proposal` changes from "added by hand".

**If the original is imported later, the forward is linked then, and the question stays.** The system does not take back a question that the engineer may have answered.

**A late original with counted forwards gives a warning in the result of the import.** It lists the whole volume counted for the forward, by lines, because the engineer may have chosen another line.

**Volume from a forward and from its original on one line needs an explicit answer, like the excess over the estimate.** `VolumeLedger` refuses with the message, the line and the quantity that are already counted, until the engineer says that it is separate work. It is not forbidden: an old text can be forwarded about new work, and a ban would lose volume. The check works in both orders and between two forwards of one original. Copies are found by the text, the first author and the time, and not by the link, because the original may be unknown. A correction belongs to its own message and to the corrected one, so forwards of both are checked. When a correction only replaces volume on the same line, the corrected message is not checked: its volume does not grow. A move to another line adds volume there, so `ChangeConfirmedWork` is checked too. The link and the volume are already in the database, so there is no new column.

**Conflicts are returned and not stored.** The same file shows them again.

## Risks / Trade-offs
- [The forward was counted on a wrong line, so the check of one line does not stop the original] → The warning of the import lists all lines. It is the only protection in this case.
- [The engineer rejects the original as a repetition, and later rejects the forward too] → No volume is left, and there is no warning. Both rejections are explicit, and the work can be added by hand.
- [m05 is rejected, its duplicate from another message is counted, and then a forward of m05 is counted] → There is no question, because the texts differ. A general rule for duplicates and forwards needs one common group.
- [A forward is accepted as an extra work, and then its original comes] → There is no warning. Extra works do not get into acts.
- [The chat is renamed] → Its messages are imported as new ones, because the name of the chat is a part of their identity.
- [A very large chat] → 3000 messages with 300 lost forwards take a few seconds under the lock. Enough for one object.
- [Work was really done twice, and the foreman forwarded the old text] → The engineer adds a proposal to the forward by hand.
- [A conflict is forgotten after the page is closed] → Accepted for the MVP.

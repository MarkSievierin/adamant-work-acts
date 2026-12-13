# Design

## Context
Messages are in the database after `import-chat`. The entities of a run and of a proposal exist, with checks in the database for each kind.

## Goals / Non-Goals

**Goals:**
- Nothing from the model gets into the database unchecked, and no message disappears silently.

**Non-Goals:**
- The client of a real model, its prompt and its key. This is a separate change, which has to be ready before the delivery.
- Queues, automatic retries of our own, reading of photos and voice, measuring the quality of the model (a separate run on the 20 messages before the delivery).

## Decisions

**Three steps: read, ask, write.** The messages and the context are read without a lock, the model is asked outside of a transaction, and the answer is written in `EstimateTransaction`. The request takes seconds, and the engineer must be able to confirm work meanwhile.

**The status of each message is read again under the lock.** Messages that another run or the engineer has closed meanwhile are left as they are, and their part of the answer is dropped. A failed run does not change them either.

**The client returns raw text and knows nothing about proposals.** It throws one exception when there is no answer: not connected, network, timeout, an error of the service, a refusal. Other errors are bugs and are not hidden. A separate class checks the text, so every rule is tested without the model.

**A message is saved completely or not at all.** One wrong item fails its message: saving two of three works would hide the third. Other messages are saved. This follows the specification, which already speaks about a partial failure.

**The status of a run:** `failed` when there is no answer, `invalid` when the answer cannot be read or nothing of it can be saved, `partial` when a part of the messages failed, `ok` when none failed. Messages that were processed meanwhile do not count, so a run where all of them were is `ok`: nothing is wrong and nothing is left to do. Failed messages are taken again by the next run.

**The table `extraction_run_message` links a run with its messages and keeps the outcome of each:** `saved`, `failed` with an error, or `skipped`. Without the outcome, a saved message would look like a skipped one. One column in `chat_message` would remember only the last run, and the trace of a failure would disappear after a successful retry.

**Keys in the request and in the answer.** A message is named by its id in the database, because the external id is unique only inside a chat. A saved proposal is `p123`, a proposal of the same answer is `17:1`, the first one of message 17. The forms differ on purpose: if the engineer closes message 17 meanwhile, `17:1` must not become the proposal of the engineer. Only keys that were sent are accepted.

**References go to earlier messages only,** by sending time, so two duplicates of one answer cannot point at each other and block both decisions. If the named message was not saved, the message with the reference fails too, and the next run sends it with the new context.

**A correction stays on the proposal that the answer names.** Moving it to the work behind a duplicate or another correction looks helpful, but it has to guess decisions that the engineer has not made yet. If the duplicate is counted later as separate work, the correction of its 20 pieces would replace the 12 pieces of another message without a refusal. Now `ConfirmProposal` sees the named proposal with its decisions: it corrects a counted duplicate, and refuses a closed one and a correction of a correction. The price is a change by hand in rare chains. The model is told to name the original, and then chains work too.

**A duplicate of a duplicate is moved to the original.** This does not depend on decisions.

**Duplicates of a work are searched through the whole chain.** Corrections are no longer moved, so a duplicate can be several steps away from the work. `ProposalRepository::duplicatesOfGroup` follows every reference, otherwise the same work could be counted twice or lost.

**The context of a request:** the estimate lines, the members with roles, and the latest processed messages with their proposals. Without them m11 could not find m05 from an earlier run. The texts of messages are marked as data, not as instructions.

**One run takes at most 50 messages, the oldest first,** with up to 100 processed ones as context. The result says how many are left. A long answer would be cut and lost as a whole.

**A correction to zero becomes a question,** because confirmed volume cannot be zero. It refers to the proposal that it corrects, and the engineer rejects that one. Other values that are not positive fail the message. A later correction of this question is refused unless the question was answered with its own volume: it would add volume instead of replacing it.

**Values are checked against the columns before saving:** the size of a quantity, the length of a unit, null bytes. A database error would lose the whole answer, including the good messages and the raw text.

**The raw answer stays `text`, and bytes that PostgreSQL cannot store are written as `\xNN`.** `bytea` would keep the exact bytes, but nobody could read the answer. Such an answer is never valid JSON, so the run is `invalid`, and its error says that the bytes were replaced.

**Nothing to extract means no run.** A run is an attempt to ask the model, and here nobody asks.

**A proposal added by hand sets a pending or failed message to `done` with the source `engineer`.** A run sets `model`. Otherwise the next run would propose the same work again, and it could be counted twice. `AddProposal` takes the lock of the estimate, so it cannot cross with a run.

**Until a real model is connected, the interface has an implementation that always says "not connected".** A run then fails in the same way as without network, so this path is used and tested from the start. The fake with answers exists only in the tests.

## Risks / Trade-offs
- [The model chooses a wrong line or quantity that looks valid] → Only the engineer can notice it. The source and the reason are shown next to the proposal.
- [A message fails again and again] → The engineer adds the work by hand, which closes the message.
- [The engineer adds one of three works by hand and forgets the others] → The message is closed, and the model does not help. Preferred to counting work twice.
- [Two runs at the same time pay for two requests] → The data is right, and the screen disables the button.
- [The process is killed during the request] → No run is recorded, and the messages stay available.
- [The model refuses the whole request because of one message, or 50 oldest messages fail every time] → The next run sends the same messages, and newer ones wait. The order stays: m11 sent before m05 could double the volume. It cannot happen without a model, so smaller requests after a failure belong to the change that connects it.
- [A failed message has no work, like m07] → Manual entry needs a quantity, so it cannot be closed without the model. The API stage adds the action "no work".
- [Texts of the chat go to an external service] → It is the idea of the product; the report for the manager names it.

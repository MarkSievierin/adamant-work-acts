# Design

## Context
`ExtractProposals`, `AnswerParser` and the interface `LanguageModel` are ready and tested with a fake. Only an implementation of the interface is missing.

## Goals / Non-Goals

**Goals:**
- A real model proposes work from any file in the format of the chat.
- Its failures are understandable to the engineer and do not stop the work.

**Non-Goals:**
- A second provider, a choice of the model on the screen, queues, streaming, reading of photos.
- Splitting a request after a refusal.
- An automatic measurement of quality.

## Decisions

**The official SDK `anthropic-ai/sdk`, with the HTTP client of Symfony.** The SDK has typed errors. It finds the HTTP client itself, because it applies our timeout and recognises it only then. A test passes its own HTTP client, so it replaces the network and nothing else.

**The model is `claude-opus-5-5` by default, with the effort `high`.** A wrong quantity costs more than a request. `ANTHROPIC_MODEL` changes the model without code. Haiku 5.5 is 40 times cheaper per token and can be compared on the same messages later.

**Without a key, `NotConnectedModel` stays.** An empty key is a normal state and not an error at the start. The key is passed to the SDK explicitly, so the SDK does not look for other credentials.

**The format of the answer is enforced by a JSON schema, and `AnswerParser` still checks everything.** The schema guarantees the structure only. It cannot know which lines and references exist, and a refused or cut answer may not match it.

**Instructions are separate from the data.** The system prompt has the rules. The estimate, the members, the context and the messages go as one JSON document in the user message, which the rules call data. A message that looks like a command can at most give a wrong proposal: the model has no tools, and only the engineer confirms volume.

**The instructions state rules and do not quote the 20 messages.** Otherwise the check on them would prove nothing. The main rules: only finished work; a missing fact is a question; work outside of the estimate is extra and not a similar line; a correction and a duplicate name the original work; explanations are in Ukrainian.

**Failures become `ModelUnavailable` with a text in Ukrainian for each kind.** For an unexpected refusal of the service the text has its status and message, for example about the balance. The key and the request are never in it. Other exceptions are bugs and are not hidden.

**A cut answer is returned as it came.** It is an answer, so the raw text is kept and the run is `invalid`. The text of the error mentions that the answer may be cut.

**At most 25 messages in a run, 32 000 tokens for the answer, 5 minutes for a request, no automatic retries.** Thinking of the model is a part of these tokens. 50 messages with thinking could be cut and lost as a whole. A retry after a timeout may be paid twice, and after a limit the SDK waits as long as the service says, even for an hour. The messages stay available, so the engineer starts the run again. The 20 messages of the task still fit into one run.

**The fallback of the service is on.** If the safety filter of Claude declines a request, the service asks another Claude model itself. It is one parameter (beta), and it makes a blocked chat less likely. The run keeps the name of the configured model even if another one has answered. Without streaming the service leaves out the text of the declined model, so the answer is not mixed from two.

## Check with the real model
Done by hand, with the key of the owner and a separate database. It is not a part of the test command.
1. Before the first request, the expected result is written down for the 20 messages and for 6-8 new ones: another wording, a typo, a correction, a duplicate by another person, plans instead of work, a text that tries to command the model.
2. A run is compared with it. An error that matters: invented volume, a lost work, a question replaced by a guess, extra work bound to a line, a correction or a duplicate taken as new work.
3. The instructions are changed only by general rules. At most 10 runs; the cost of each is counted from the tokens.
4. The final instructions are run three times, because answers differ.
5. The result, with the remaining errors, goes to the report for the manager.

## Risks / Trade-offs
- [The model chooses a wrong line or quantity that looks valid] → The engineer sees the source and the reason, and confirms every proposal.
- [The same messages give different answers] → Three final runs show how stable it is. Saved messages are not sent again.
- [One message makes the model decline the whole request, and the next run meets it again] → The fallback makes it rarer, and the engineer closes the message by adding work by hand. A message without work cannot be closed until the API stage adds "no work". Splitting is in the list of improvements.
- [The fallback is a beta and may change] → The failure is visible as a refusal of the service, and the parameter can be removed in one place.
- [The chat goes to an external service] → It is the idea of the product; the report for the manager names it.
- [The key leaks] → It is only in `.env`, which Git and the Docker image ignore. The check never prints the settings of the container.

# Proposal

## Why
All rules work, but only the console and the tests can use them. The screen needs an API, and the engineer needs a clear text for every refusal.

## What Changes
- Endpoints for everything the engineer does: import a chat, extract proposals, decide about them, change confirmed volume and prices, compose acts and change their status.
- Lists for the screen: messages with proposals, the estimate with volumes, acts, extra works, and the runs of the extraction with their states.
- One format of a refusal: a code, a text in Ukrainian and details.
- New action "no work": the engineer closes a message that the model could not process.
- Numbers that do not fit into the database are refused with a text and not with an error 500.

There is no screen in this change. It starts after `queue-extraction` is merged.

## Capabilities

### New Capabilities
- `engineer-api`: what the API shows, how it refuses, which input it accepts.

### Modified Capabilities
- `message-extraction`: closing a message without work.
- `completion-acts`: an act with a total that cannot be stored.

## Impact
- New controllers, `App\Http` (classes of requests, refusals) and `App\View` (queries for the lists).
- New use case `Application/Extraction/CloseWithoutWork`.
- `Quantity` also checks the upper limit, `Act` checks its total.
- The rule that chooses the line of a correction moves out of `ConfirmProposal`, so that the list can show the same line.
- New packages: `symfony/serializer`, `symfony/validator` and what they need to read types.
- No migration. The console commands stay.

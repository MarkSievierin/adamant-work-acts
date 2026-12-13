# Proposal

## Why
The extraction works only with a stand-in that says "not connected". The task requires a real language model, so without it there is no MVP.

## What Changes
- Claude answers the extraction requests through the official PHP SDK.
- The key and the model are settings. Without a key the application works as now: a run fails with a clear text, and work is added by hand.
- Each kind of failure has its own text for the engineer: wrong key, no access or money, limit of requests, timeout, overloaded service, refusal.
- The model gets instructions, a strict format of the answer, and the chat marked as data.
- One run takes at most 25 messages instead of 50, so that a long answer is not cut.
- The quality is checked by hand on the 20 messages of the task and on a few messages written for this check.

There are no endpoints and no screen in this change.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `message-extraction`: connection by settings, reasons of failures, a cut answer, texts of the chat as data.

## Impact
- New classes in `App\Extraction`; `services.yaml` chooses the model by the key.
- New packages: `anthropic-ai/sdk`, `symfony/http-client`, `nyholm/psr7`.
- `docker-compose.yml`, `.env.example` and `README.md` get `ANTHROPIC_API_KEY` and `ANTHROPIC_MODEL`.
- No migration.
- Texts of the chat, names and roles of its members, and names of the estimate lines go to an external service. Prices do not.

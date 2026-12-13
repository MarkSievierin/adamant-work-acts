# Proposal

## Why
The engineer copies finished work from the chat by hand. The model should propose it, with the source and without guesses, and its failures must not stop the work or damage the data.

## What Changes
- Messages that are pending or failed are sent to the model, and its answer becomes proposals.
- The answer is checked before it is saved. Usable messages are saved, the others are marked as failed with a reason.
- Every run shows its messages and what happened to each. A run that saved only a part has the new status `partial`.
- A correction to zero becomes a question.
- A proposal added by hand closes the extraction of its message, so the model does not propose the same work again.
- The model is behind an interface. No real model is connected in this change: the application works without it, and a run fails with a clear text.
- A console command starts the extraction until the API exists.

There are no endpoints and no screen in this change. It starts after `import-chat` is merged.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `volume-confirmation`: a correction of a correction is refused, and duplicates are found through a chain of corrections.
- `message-extraction`: partly usable answers, messages of a run, corrections, simultaneous runs and manual entry.

## Impact
- New `App\Extraction` (the interface of the model, the request, the check of the answer) and the use case `Application/Extraction/ExtractProposals`.
- A migration: the table `extraction_run_message` and the status `partial`.
- `AddProposal` runs in `EstimateTransaction`.

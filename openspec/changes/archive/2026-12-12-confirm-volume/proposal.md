# Proposal

## Why
Proposals exist only as guesses. The engineer needs to turn them into confirmed volume, because acts are composed only from it.

## What Changes
- The engineer confirms a proposal, corrects its line or quantity, or rejects it.
- The server reports the excess over the estimate and asks to acknowledge the exact amount.
- A correction replaces the confirmed quantity, or counts on its own when the original was rejected.
- Confirmed volume can be changed or rejected, but not below the volume in acts.
- The engineer can add a proposal by hand and accept an extra work with a note.

There are no endpoints and no screen in this change.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `volume-confirmation`: corrections of a rejected original, final rejection, changes of confirmed volume, duplicates.

## Impact
New use cases in `backend/src/Application/Volume/`, locks and sums in `backend/src/Repository/`, rules in the entities. New dependency `symfony/clock`.

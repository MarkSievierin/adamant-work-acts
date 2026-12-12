# Proposal

## Why
The third review found orders of decisions about duplicates and extra works that double the volume, lose it without a warning, or leave volume that cannot be rejected.

## What Changes
- An accepted extra work no longer prevents the engineer from rejecting the original proposal.
- A correction is refused when the work is already counted by a duplicate of the rejected original, or when it corrects a duplicate without volume.
- Work is not rejected while a duplicate is closed because of it.
- A duplicate is counted as volume only after the original is decided.
- The advice in the refusals fits duplicates and extra works.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `volume-confirmation`: corrections and duplicates of rejected work, rejection of work with closed duplicates.

## Impact
`ConfirmProposal`, `RejectProposal`, `ProposalRepository`, texts of refusals. No change of the database.

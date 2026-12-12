# Proposal

## Why
A review found sequences in which corrections doubled the volume, lost it, or left it on the wrong line. The result depended on the order of the decisions.

## What Changes
- An original proposal and its corrections form a group with at most one active volume.
- A correction can move the volume to another line.
- Agreeing with a duplicate of rejected work is refused.
- A refused operation leaves no changes in memory.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `volume-confirmation`: corrections, rejection of corrections, duplicates.

## Impact
`ConfirmProposal`, `RejectProposal`, `VolumeBook`, `EstimateTransaction` and their tests. The plan of `compose-acts` gets the cases that the review found missing.

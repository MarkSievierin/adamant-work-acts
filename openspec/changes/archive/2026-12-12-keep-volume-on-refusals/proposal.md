# Proposal

## Why
The second review found three places where the engineer follows the server and still loses or doubles the volume.

## What Changes
- A duplicate is judged by the volume of the group, not by the status of one proposal, and only after the original is decided.
- A correction that holds the volume is not rejected while another decision of its group is confirmed.
- The advice in the refusals no longer leads to double volume.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `volume-confirmation`: unclear corrections and duplicates of rejected work.

## Impact
`AgreeWithDuplicate`, `RejectProposal`, texts of refusals. No change of the design: the group rule stays.

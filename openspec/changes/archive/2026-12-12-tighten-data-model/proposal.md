# Proposal

## Why
A review of the data model found cases that lead to double or lost volume but are not described in the specs, and checks that the tests did not protect.

## What Changes
- A correction can be confirmed only after the proposal that it corrects.
- A message with a known id but different content is reported as a conflict.
- An estimate without lines, or with more decimal places than the system stores, stops the start.
- The counter of act numbers is removed from `estimate`.
- The database also refuses acts with a non-positive number, a negative VAT rate or a negative total.
- The test database is created from scratch for every run.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `volume-confirmation`: order of confirming a correction and its original.
- `message-extraction`: messages with the same id and different content.
- `reference-data`: invalid estimate files.

## Impact
The initial migration is edited in place, because it has not been released. A local database that already has it must be recreated: `docker compose down -v`.

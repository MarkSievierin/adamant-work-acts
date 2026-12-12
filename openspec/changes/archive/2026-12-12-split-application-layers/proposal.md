# Proposal

## Why
`ReferenceDataLoader` parsed JSON, checked numbers, decided what to load and saved the result. The services for confirmed volume and acts would repeat this mix, so the layers are separated before they are written.

## What Changes
- Parsing, use cases and storage are separate classes.
- `Decimal::parse` is the only entry for numbers from outside. It also refuses formats such as `1e3`.
- The test script always uses the test environment, so it cannot drop the working database.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
None. The requirements do not change.

## Impact
Code of the reference data loading, number columns of the entities, `backend/bin/run-tests.sh`, `AGENTS.md`.

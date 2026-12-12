# Proposal

## Why
The services that confirm volume and compose acts need tables whose constraints already exclude impossible data. Without them, every mistake in the code becomes a mistake in an act.

## What Changes
- Tables for the estimate, chat messages, model runs, proposals, confirmed volume, extra works and acts.
- Database constraints for every rule that can be checked within one row or with a unique index.
- The estimate and the chat members are loaded when the application starts.
- A test command that also fails when the migrations do not match the entities.

There is no business logic and no API in this change.

## Capabilities

### New Capabilities
- `reference-data`: loading of the estimate and the chat members.

### Modified Capabilities
None. `message-extraction`, `volume-confirmation` and `completion-acts` already require the rules that the constraints enforce.

## Impact
- New migration. The application applies it on start.
- New files `backend/data/koshtorys.json` and `backend/data/komanda.json`.
- The container entrypoint loads the data after the migrations.

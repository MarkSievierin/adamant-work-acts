# Proposal

## Why
The model answers in 25-30 seconds and sometimes longer. As a part of a web request this is fragile: our web server stops a request after 30 seconds, and the engineer has to wait with the page open. The engineer should start the extraction, go on working and see what happens to it.

The task lists queues among the things that the MVP does not need. This is a deliberate decision of the owner. It is kept as small as possible: no broker and no new packages.

## What Changes
- The start of an extraction only creates a run with the status `queued`.
- A worker, a second container of the same image, takes the run, asks the model and saves the result.
- A run has the new statuses `queued` and `running`, and the times of its start and end.
- Only one run can be queued or running, so a double click does not pay twice.
- A run that was interrupted is marked as failed and can be started again.
- The command `app:extract-proposals` only queues a run, until the API can do it. The work is done by `app:extraction-worker`.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `message-extraction`: the extraction runs in the background and its state is visible.

## Impact
- A migration for `extraction_run`.
- `ExtractProposals` is split: `QueueExtraction` creates the run, `ExtractProposals` works on an existing one.
- `docker-compose.yml` gets the service `worker`. Only the worker gets the key of the model. `docker compose up` still starts everything.
- The list of runs comes with `add-api`, the page with the screen.

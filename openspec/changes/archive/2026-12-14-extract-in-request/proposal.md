# Extract in the request, without a queue

## Why
The task says that queues are not needed and an ordinary request to the model is enough. The main branch uses a small queue on purpose. This branch is the same application for those who want to follow the task literally.

## What Changes
- The request that starts the extraction also asks the model and saves its answer. It has its own time limit, because the model answers in 24-32 seconds and the web server stops a request after 30.
- The worker, its command and its container are removed. The application gets the key of the model.
- The console command `app:extract-proposals` does the whole extraction and prints its result.
- An interrupted run is marked as failed by the next start of the server or of the extraction, not by a start of the worker.
- The screen waits for the extraction without blocking other actions.

## Capabilities

### Modified Capabilities
- `message-extraction`: the extraction runs inside the request, interrupted runs.
- `engineer-api`: the start answers when the run is finished.
- `engineer-screen`: work goes on during the extraction.

## Impact
- `backend/`: a use case `RunExtraction`, the controller of the runs, the console command. The database does not change, so both branches can work with the same volume.
- `frontend/`: the start of the extraction.
- `docker-compose.yml`, README, `AGENTS.md`, `docs/`.

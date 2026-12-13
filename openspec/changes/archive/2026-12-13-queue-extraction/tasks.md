# Tasks

Every task starts with the tests of its scenarios.

## 1. Data
- [x] 1.1 Migration and entity: statuses `queued` and `running`, times, the model is empty while queued; constraints and the unique active run have tests; runs that exist stay valid

## 2. Queue
- [x] 2.1 `QueueExtraction`: creates a run, refuses a second active one, creates none when there is nothing to extract
- [x] 2.2 `ExtractProposals` works on an existing run; the existing scenarios of the extraction pass
- [x] 2.3 A run whose messages were all processed while it was queued ends as `ok` without a request to the model

## 3. Worker
- [x] 3.1 `app:extraction-worker` with `--once`; `app:extract-proposals` only queues a run
- [x] 3.2 An interrupted run is marked as failed at the start, and its messages can be sent again
- [x] 3.3 A second worker waits and does not touch the run of the first one; checked with two processes

## 4. Integration
- [x] 4.1 The service `worker` in `docker-compose.yml`; only it gets the key; `docker compose up` from an empty database starts everything
- [x] 4.2 In the production image: a slow model of 40 seconds, and a worker that is killed in the middle of a run
- [x] 4.3 One real run through the queue
- [x] 4.4 Break the rules one by one and check that a test fails for each
- [x] 4.5 Update `README.md` and `AGENTS.md`; run the tests and `composer check` without errors

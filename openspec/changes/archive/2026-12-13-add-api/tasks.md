# Tasks

Tests go through HTTP and a real database. The scenarios of refusals are written first.

## 1. Base
- [x] 1.1 Refusals: `RuleCode` gives 404, 409 or 422; the format is the same for a broken JSON, an unknown path under `/api` and an unexpected error, which shows no details
- [x] 1.2 Classes of requests with `#[MapRequestPayload]` and constraints: strings for numbers, dates, unknown and missing fields, length of texts, null bytes; a test for each refusal with its Ukrainian text
- [x] 1.3 Limits in the domain: the size of a quantity and of a price, the total of an act

## 2. Lists
- [x] 2.1 Estimate with planned, confirmed, in acts, available, the excess and totals
- [x] 2.2 Messages with members, proposals, volume, the reason of a failure, the line for confirmation and `unit_differs`; the number of queries does not depend on the number of messages
- [x] 2.3 Acts and extra works

## 3. Actions
- [x] 3.1 Import: counters, conflicts, warnings; a missing, too large and wrong file
- [x] 3.2 Start of the extraction: queued, already active, nothing to extract; the list of runs and one run for each state
- [x] 3.3 Decisions about proposals and changes of confirmed volume, with the excess and separate work
- [x] 3.4 "No work", also at the same time as a run
- [x] 3.5 Price, acts and their statuses, notes of extra works

## 4. Integration
- [x] 4.1 One test goes the whole way through HTTP: import, extraction by the worker with a fake, decisions, act № 1, agreement, act № 2, cancellation; the numbers are those of the task
- [x] 4.2 Break the rules one by one and check that a test fails for each
- [x] 4.3 Update `README.md` and `AGENTS.md`; run the tests and `composer check` without errors

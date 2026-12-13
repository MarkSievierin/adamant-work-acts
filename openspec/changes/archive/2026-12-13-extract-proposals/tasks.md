# Tasks

Every task starts with the tests of its scenarios. No test sends a request to the model.

## 1. Data
- [x] 1.1 Migration and entities for the messages of a run, their outcomes and the status `partial`; the mapping matches the schema, and a message cannot be in one run twice

## 2. Answer of the model
- [x] 2.1 Check the structure and the fields of each kind; a test for each refusal passes, including values that do not fit into the columns
- [x] 2.2 Resolve references, including duplicates of duplicates, unknown keys, later messages and messages that were not saved
- [x] 2.3 Turn a correction to zero into a question

## 3. Use case
- [x] 3.1 Interface of the model and a fake; send only pending and failed messages, never forwards
- [x] 3.2 Save proposals, statuses and the source `model`; the 20 messages with a written answer give the expected proposals
- [x] 3.3 Runs that are failed, invalid and partial; a retry sends only the failed messages; broken bytes of the raw answer are stored; nothing to extract creates no run
- [x] 3.4 `AddProposal` closes the message under the lock with the source `engineer`; a message processed by the model keeps `model`

## 4. Concurrency
- [x] 4.1 Two processes extract the same messages; proposals exist once, and the test fails without the second check
- [x] 4.2 The estimate is not locked while the model answers
- [x] 4.3 A proposal added by hand during the request is not doubled

## 5. Without a model
- [x] 5.1 The application starts without a model, and a run fails with a clear text
- [x] 5.2 Console command `app:extract-proposals` that prints the status of the run and the reasons of failures

## 6. Integration
- [x] 6.1 Break the rules one by one and check that a test fails for each
- [x] 6.2 Run the tests and `composer check` through Docker Compose without errors

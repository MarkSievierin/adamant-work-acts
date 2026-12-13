# Tasks

Every task starts with the tests of its scenarios. Automated tests replace the network and never send a request to the model.

## 1. Client
- [x] 1.1 Add the packages; `ClaudeModel` sends the model, the schema, the instructions and the data; a test reads the sent request and finds no prices in it
- [x] 1.2 Return the text of the answer, also when it is cut; skip blocks that are not text
- [x] 1.3 A text for each kind of failure: key, access, balance, limit, timeout, network, overloaded service, refusal; a test for each passes, and no text has the key

## 2. Instructions and format
- [x] 2.1 JSON schema of the answer; a test checks that its kinds and fields match `ProposalKind` and `AnswerParser`
- [x] 2.2 Instructions with the rules of the specification, without quotes from the 20 messages

## 3. Settings
- [x] 3.1 `ANTHROPIC_API_KEY` and `ANTHROPIC_MODEL` in `docker-compose.yml` and `.env.example`; without a key `NotConnectedModel` is used; tests never get the key
- [x] 3.2 At most 25 messages in a run

## 4. Integration
- [x] 4.1 Break the rules one by one and check that a test fails for each
- [x] 4.2 Update `README.md` and `AGENTS.md`; run the tests and `composer check` through Docker Compose without errors

## 5. Check with the real model (needs the key of the owner)
- [x] 5.1 Write the expected results before the first request
- [x] 5.2 Run, compare and correct the instructions, at most 10 runs
- [x] 5.3 Three final runs; record the result, the remaining errors and the cost

# Tasks

## 1. Server
- [x] 1.1 `RunExtraction`: a run from the start to the end, nothing to extract, an interrupted run, a run left queued
- [x] 1.2 Two starts at the same moment, work during a run and a killed request, with real processes
- [x] 1.3 The API answers with the finished run, with its own time limit
- [x] 1.4 The console command does the extraction and prints the result; the worker is removed

## 2. Screen and Docker
- [x] 2.1 The extraction does not block other actions
- [x] 2.2 One container; the key goes to the application

## 3. Documents
- [x] 3.1 README, `AGENTS.md` and `docs/` describe this variant

## 4. Checks
- [x] 4.1 Tests, `composer check`, `openspec validate --all --strict`
- [x] 4.2 On the production image: an answer after 40 seconds, a closed page, a restart in the middle of a run
- [x] 4.3 Independent review

# Tasks

The code starts after the approval of this plan, on `feature/add-screen` from the updated `main`.

## 1. Base
- [x] 1.1 `vitest`, the script `test`, tests in the stage `frontend` of the image; check that a failing test stops the build. The address of the API for development as a setting
- [x] 1.2 Types of the answers, one function for requests: 204, a refusal with a code and details, an answer without JSON, no connection; tests
- [x] 1.3 Tests first, then code: the body of a confirmation (as shown, changed, cleared, missing), consents (one, both in a row, changed excess, other refusals), the comma, the body of an act (everything by default, a part, cleared, strings stay strings), the line of a wrong quantity
- [x] 1.4 Reading of the lists, one action at a time, questions and refusals inside the page, tabs, the CSS file by the section "Look"
- [x] 1.5 `rest_without_vat` in `GET /estimate`, the test first: 33684.17 without acts, 29837.17 with an act of 3847.00 and a cancelled one, -4785.83 with 1000 m of line 1 in an act

## 2. The way that cannot be cut
- [x] 2.1 Messages with proposals: source, marks, reason, decision, present volume; the filter "only what waits for a decision"
- [x] 2.2 Confirm, correct, reject, agree with a duplicate, count it, accept as an extra work; both questions of the server
- [x] 2.3 Work by hand and "no work"; change and rejection of confirmed volume
- [x] 2.4 Estimate with volumes, excess, totals and the change of a price
- [x] 2.5 Acts: form, list, one act, statuses from `next_statuses`
- [x] 2.6 Upload of a chat with counters, warnings and conflicts; start of the extraction, runs, polling

## 3. The rest
- [x] 3.1 Extra works with notes; messages of one run
- [x] 3.2 The tab in the address

## 4. Check in the browser
On `acts-e2e`, port 8099, without a key. Never on the database of the owner.
- [x] 4.1 Without the model: upload twice (20 new, then 20 skipped), a file with a changed m03, a run that fails with its reason, 35 m of line 1 added to m03 by hand and confirmed, m07 closed without work
- [x] 4.2 With proposals as in `WholeWayTest`, on an empty database: m11 before m05 is refused; m08 on line 2; m14 asks about 25 m; m13 is closed as a duplicate. Confirmed by lines 1-15: 35, 105, 185, 0, 12, 8, 16, 2, 1, 22, 7, 0, 30, 6, 140
- [x] 4.3 Act № 1 with 35 of line 1, 100 of line 3 and 1 of line 9: 4883.45 + 976.69 = 5860.14; sent, agreed, no buttons left. The rest of the estimate is 28800.72
- [x] 4.4 The price of line 3 becomes 17.00. Act № 1 keeps 16.87. Act № 2 with 85 of line 3: 1445.00 + 289.00 = 1734.00; after the cancellation 85 are available again
- [x] 4.5 40 m of line 3 added to the forward m15: the question about separate work, then about 65 m, then 225 m confirmed; after the rejection 185 m
- [x] 4.6 A cleared quantity, "35,5", "1.2345" in an act, a double click with a slow answer, a stopped server, a decision made in another window
- [x] 4.7 A run goes through queued, running and partial while the page is open and after a reload; the messages appear without a reload
- [x] 4.8 The requests of 4.2-4.5 are compared with what the page showed; the console has no errors
- [x] 4.9 Screenshots of all tabs at 1280 and 1920 px: nothing is cut off, long messages and names of lines are readable. The owner looks at them before the commit

## 5. Finish
- [x] 5.1 `README.md` (status, the way of the engineer, tests of the screen) and `AGENTS.md` (structure and rules of `frontend/`)
- [x] 5.2 Tests of the server, `composer check`, build of the image, `openspec validate --all --strict`
- [x] 5.3 Independent review on a copy without `.env`, before the commit

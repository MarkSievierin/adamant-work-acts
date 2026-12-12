# Tasks

Every task starts with the tests of its scenarios.

## 1. Calculation
- [ ] 1.1 Create an act with lines, copies, amounts and VAT; unit tests with 3468.95 / 693.79 / 4162.74, VAT 11.07 and 35.5 × 16.87 = 598.89 pass
- [ ] 1.2 Add the transitions to `ActStatus`; a test of every pair of statuses passes

## 2. Use cases
- [ ] 2.1 Compose an act from available volume; scenarios 120/100/15, 20/21 and the invalid lines pass
- [ ] 2.2 Send, agree and cancel; scenarios of the final act and the number after a cancellation pass
- [ ] 2.3 Change the price of a line; a draft keeps 45.19 and a new act takes 48.00

## 3. Concurrency
- [ ] 3.1 Two processes create an act with the same 20 m; exactly one act exists, and the test fails when the lock is removed
- [ ] 3.2 One process agrees and another cancels the same act; exactly one succeeds
- [ ] 3.3 One process creates an act and another rejects or reduces the same volume; confirmed volume never goes below the acts

## 4. Integration
- [ ] 4.1 Run the tests and `composer check` through Docker Compose without errors

# Tasks

Every task starts with the tests of its scenarios.

## 1. Foundation
- [x] 1.1 Add the lock of the estimate and the query of planned, confirmed, in acts and available volume; repository tests pass, including a cancelled act and a stale line price; an operation waits while another connection holds the lock
- [x] 1.2 Add the family of rule errors and the clock; used by the tests of group 2

## 2. Decisions on proposals
- [x] 2.1 Confirm work and a completed question, with the excess over the estimate; scenarios 160/185 and m08 pass
- [x] 2.2 Reject a pending and a confirmed proposal; scenarios of the final rejection pass
- [x] 2.3 Confirm a correction; all scenarios of m05 and m11 pass
- [x] 2.4 Agree with a duplicate or count it as volume; both scenarios pass

## 3. Changes and extra works
- [x] 3.1 Change the line or quantity of confirmed volume; scenarios 120/100/90 and the moved cable pass
- [x] 3.2 Accept an extra work and edit its note; scenario m18 passes
- [x] 3.3 Add a proposal by hand; it has no model run and can be confirmed

## 4. Integration
- [x] 4.1 Confirm the proposals of all 20 messages in one test; the confirmed volume of each line equals the manual calculation
- [x] 4.2 Run the tests and `composer check` through Docker Compose without errors

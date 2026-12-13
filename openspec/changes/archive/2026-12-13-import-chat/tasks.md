# Tasks

Every task starts with the tests of its scenarios.

## 1. File format
- [x] 1.1 Parse messages with optional text, forward and attachments; the file of the task gives 20 messages
- [x] 1.2 Refuse broken files with the position of the error; a test for each kind of error passes

## 2. Import
- [x] 2.0 Migration and enum for `processed_by`; the database refuses `done` without a source and a source without `done`
- [x] 2.1 Import new messages and skip known ones; 20 / 0 and then 0 / 20
- [x] 2.2 Report conflicts of text, author and time; the m03 scenario and a repeated id inside one file pass
- [x] 2.3 Link forwards; m15, a missing original, an ambiguous original and a late original pass
- [x] 2.4 Warn when a late original has forwards with counted volume; the warning names m15, line 3 and 40 m
- [x] 2.5 Console command `app:import-chat` that prints the result; importing the file of the task twice gives 20 new and then 20 skipped

## 3. Volume of a forward and its original
- [x] 3.1 Refuse the second volume on the same line without an explicit answer; both orders, two forwards and a correction pass
- [x] 3.2 Accept it as separate work; 40 m and 40 m give 80 m, and the excess over the estimate is still checked

## 4. Concurrency
- [x] 4.1 Two processes import the same file; every message exists once, and the test fails without the lock
- [x] 4.2 Findings of the review: forwards of corrections, two forwards of an unknown original, a late mark of a forward, the byte order mark, a repeated migration

## 5. Integration
- [x] 5.1 Break the rules one by one and check that a test fails for each
- [x] 5.2 Run the tests and `composer check` through Docker Compose without errors

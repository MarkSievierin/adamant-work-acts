# Tasks

## 1. Tests
- [x] 1.1 Recreate the test database on every run; a constraint removed from the migration makes the tests fail
- [x] 1.2 Add missing forbidden rows and a list of allowed states to `SchemaConstraintsTest`
- [x] 1.3 Add tests for an invalid estimate; they fail before the loader is changed

## 2. Fixes
- [x] 2.1 Remove the act number counter and add the act constraints; `SchemaConstraintsTest` passes
- [x] 2.2 Refuse an invalid estimate; `ReferenceDataLoaderTest` passes

## 3. Integration
- [x] 3.1 Start from an empty database, run the tests and `composer check` through Docker Compose without errors

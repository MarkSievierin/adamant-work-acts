# Tasks

## 1. Numbers
- [x] 1.1 Add `Decimal::parse` and use its scales in the entities; `DecimalTest` and `doctrine:schema:validate` pass

## 2. Layers
- [x] 2.1 Split the loader into parsers, repositories and use cases; parser tests run without a database, and the loading tests pass
- [x] 2.2 Describe the layers in `AGENTS.md`

## 3. Test script
- [x] 3.1 Force the test environment; a run inside the production container keeps the working database

## 4. Integration
- [x] 4.1 Run the tests and `composer check` through Docker Compose without errors

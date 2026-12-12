# Tasks

## 1. Data model
- [x] 1.1 Add enums and entities; `doctrine:schema:validate` reports a correct mapping
- [x] 1.2 Add the migration with constraints; it runs up and down, and the schema matches the entities
- [x] 1.3 Test every constraint group and compare each enum with its `CHECK`; `SchemaConstraintsTest` passes

## 2. Reference data
- [x] 2.1 Add the loader and the `app:load-reference-data` command; `ReferenceDataLoaderTest` passes
- [x] 2.2 Load the data on start; after a restart the price changed by hand is kept

## 3. Integration
- [x] 3.1 Run the tests and `composer check` through Docker Compose without errors

# Design

## Context
The command, the JSON format, the rule about a repeated load and Doctrine calls were in one class.

## Goals / Non-Goals

**Goals:**
- One place for each reason to change: the file format, the scenario, the queries.
- File formats can be tested without a database.

**Non-Goals:**
- Full hexagonal architecture.

## Decisions

**Use cases own the transaction.** They call `flush()`, and repositories do not. Only the use case knows when its work is complete.

**Repositories have no interfaces.** There is one implementation, and the tests use real PostgreSQL. The language model client will have an interface, because it needs a fake.

**Numbers stay `BcMath\Number`, without `Money` and `Quantity` classes.** `Number` is already exact and immutable. Own value objects would need Doctrine types and arithmetic of their own, while the MVP calculates amounts in a few places.

**The entities use the same scale constants as `Decimal`.** The parser and the mapping cannot disagree, and `doctrine:schema:validate` compares the mapping with the migration.

## Risks / Trade-offs
- [The file is parsed before the check for an existing estimate, so a broken file also stops a restart] → The file is a part of the image, so it is found at the first start of that image.

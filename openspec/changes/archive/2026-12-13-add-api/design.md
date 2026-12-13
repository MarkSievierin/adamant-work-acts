# Design

## Context
Use cases accept ids and throw `RuleViolation` with a code, a text and details. The system has one estimate and one user, without login. The extraction already runs in the background (`queue-extraction`).

## Goals / Non-Goals

**Goals:**
- Controllers only translate: a request into a use case, a result into JSON, a refusal into a status.
- The screen can be built without calculations of its own.

**Non-Goals:**
- The screen, login, roles, pages of a list, versions of the API.

## Endpoints

| Method and path | Body | Result |
|---|---|---|
| `GET /api/estimate` | | object, lines with volumes, totals |
| `PATCH /api/estimate-lines/{id}` | `price` | 204 |
| `GET /api/messages` | | messages with proposals |
| `POST /api/imports` | file in the field `file` | 200, counters, conflicts, warnings |
| `POST /api/extraction-runs` | | 202, `id` of the queued run; 200 with `id: null` when there is nothing to extract |
| `GET /api/extraction-runs` | | the latest 50 runs with their state, times and counters, and how many messages are still not processed |
| `GET /api/extraction-runs/{id}` | | one run with its messages and the reasons of failures |
| `POST /api/messages/{id}/proposals` | `line_id` or `description`, `qty`, `unit` | 201, `id` |
| `POST /api/messages/{id}/no-work` | | 204 |
| `POST /api/proposals/{id}/confirm` | `line_id`, `qty`, `acknowledged_excess`, `separate_work`, all optional | 204 |
| `POST /api/proposals/{id}/accept-extra` | `description`, `unit`, `qty`, `note`, all optional | 201, `id` |
| `POST /api/proposals/{id}/agree-duplicate` | | 204 |
| `POST /api/proposals/{id}/reject` | | 204 |
| `PATCH /api/confirmed-works/{id}` | as in `confirm` | 204 |
| `GET /api/extra-works` | | list |
| `PATCH /api/extra-works/{id}` | `note` | 204 |
| `GET /api/acts`, `GET /api/acts/{id}` | | acts with totals; one act with lines |
| `POST /api/acts` | `date_from`, `date_to`, `lines: [{line_id, qty}]` | 201, `id` |
| `PATCH /api/acts/{id}` | `status` | 204 |

## Decisions

**A refusal is `{"error": {"code", "message", "details"}}`.** One listener turns `RuleViolation` into it. 404: not found. 422: the input is wrong by itself (a quantity, a price, a period, a file, an empty act). 409: the input is fine, but the state does not allow it, for example the excess over the estimate with `over_by`. `RuleCode` knows its group, so a new code cannot be forgotten. The screen shows `message` as it is and reads only `code` and `details`.

**An unexpected error is a 500 in the same format with a general text.** Details go to the log and not to the engineer.

**Quantities and money are strings in both directions: `"35.5"`, `"16.87"`.** A JSON number becomes a float in JavaScript and in PHP. A number instead of a string is refused.

**An unknown field is refused.** With a typo in `qty` the server would silently confirm the quantity of the model.

**Requests are read in the standard way of Symfony: a class for each body, `#[MapRequestPayload]`, Serializer and Validator.** A Symfony developer knows it, and a new field is one line. Extra fields are switched off in the context of the serializer. The constraints have texts in Ukrainian. A wrong type has one common text with the name of the field, because Serializer reports it in English.

**Quantities and money are strings in these classes too, and `Decimal::parse` turns them into `Number`.** It stays the only entry for numbers, so a constraint of our own calls it and does not repeat its rules.

**The limits that protect the data stay in the domain.** `Quantity` refuses what does not fit into `numeric(12,3)`, and `Act` a total that does not fit into `numeric(14,2)`. So the console and the tests have them too. The classes of requests check only types, decimal places and the length of texts.

**Lists are read by separate classes in `App\View`, with a fixed number of queries.** A list through entities would ask the database for every message. `VolumeRepository` stays the only calculation of available volume.

**The list of messages shows volume from `confirmed_work` and not from the status of a proposal.** A confirmed proposal may have no volume: an agreed duplicate, or work replaced by a correction.

**A proposal shows the line that will be used if the engineer only presses "confirm".** For a correction it depends on the original and on its current volume. The rule is moved into one place, and both the list and `ConfirmProposal` use it.

**A proposal has the mark `unit_differs` when its unit is not the unit of its line.** The quantity is counted in the unit of the line, and the engineer should notice it.

**"No work" creates a proposal of the kind `none` with the reason "marked by the engineer".** Every processed message has a visible result, and a wrong click can be repaired by adding work by hand. It is allowed only for a message that is pending or failed. The estimate is locked, so it cannot cross with a run.

**The screen asks for the list of runs again while one is active.** A request every two seconds is enough for one engineer and needs no open connection to the server. The raw answer of the model is not shown: it is for the developer and stays in the database.

**A chat file is at most 2 MB, the limit of PHP.** It is about 5000 messages. A larger one is refused with a text.

**Requests that change data return no data, except the id of a new record.** A decision can change several lists, so the screen loads them again.

## Risks / Trade-offs
- [There is no login: anybody who can open the address can confirm work] → The task excludes login. `README.md` and the report say that the application must not be open to the Internet.
- [The list of messages has no pages] → Enough for one object. It is checked with 3000 messages.
- [A double click adds a proposal by hand twice] → No volume appears until each is confirmed. The screen disables the button.
- [Errors of Serializer could reach the engineer in English or as a 500] → Each kind of wrong input has a test: broken JSON, wrong type, unknown field, missing field.

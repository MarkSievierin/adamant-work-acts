# Work acts

MVP for an electrical installation company. It reads a foreman's chat, proposes which estimate works were done, lets the engineer confirm them, and composes acts of completed work for the customer.

The expected behaviour is described in [openspec/specs](openspec/specs).

This is the variant without a queue: the request that starts the extraction also asks the model. The branch `main` does it in the background.

**Status:** the application starts, creates the database and loads the estimate. The import of the chat, the extraction of proposals, and the rules of confirming volume and of acts are implemented and tested. Claude is connected as the language model. The engineer does the whole work in the browser.

## Run

Docker with Compose is the only requirement.

```sh
docker compose up --build
```

Open http://localhost:8080. Migrations are applied when the container starts. If you ran `main` before, add `--remove-orphans`: its worker would keep the extraction busy.

**Do not open the application to the Internet.** There is no login, because the task excludes it: anybody who can open the address can confirm work, compose acts and start the paid extraction.

The defaults are for a local run. To change the port, or to set real secrets on a server, copy `.env.example` to `.env` and edit it.

## Language model

Create a key at https://platform.claude.com and put it into `.env` in the root of the project, which Git ignores:

```
ANTHROPIC_API_KEY=...
```

`ANTHROPIC_MODEL` is optional, the default is `claude-opus-5-5`. After a change run `docker compose up` again.

Without a key the application works, and work is added by hand. The texts of the chat, names and roles of its members, and names and units of the estimate lines are sent to Anthropic. Prices are not.

## The way of the engineer

1. **Чат і розбір**: upload a chat file and start the extraction. It takes up to a minute, and you can work on other tabs meanwhile.
2. **Повідомлення**: confirm, correct or reject the proposals, answer the questions, add work by hand. Only messages that wait for a decision are shown at first.
3. **Кошторис**: planned, confirmed, taken and available volume of each line; change of a price.
4. **Акти**: compose an act, by default from everything available, and lead it through its statuses.
5. **Додаткові роботи**: work that is not in the estimate, with notes. It never gets into an act.

The screen calculates nothing: numbers and refusals come from the server. When the server needs a consent (volume above the estimate, a forward of a counted message), the screen shows its question and repeats the request with the answer.

## Import a chat

The same file can be imported again: known messages are skipped.

```sh
curl -F file=@backend/data/povidomlennya.json http://localhost:8080/api/imports
```

A file can have at most 2 MB, about 5000 messages. The console does the same without this limit:

```sh
docker compose exec app php bin/console app:import-chat data/povidomlennya.json
```

## Extract proposals

```sh
curl -X POST http://localhost:8080/api/extraction-runs
```

The request sends the messages that are not processed yet to the language model and saves its answer as proposals, which the engineer has to confirm. It ends together with the run, usually after 25-30 seconds, and has its own time limit for that. The run is finished even when the page is closed. The command `docker compose exec app php bin/console app:extract-proposals` does the same and prints the result.

The table `extraction_run` is the history: `running`, then `ok`, `partial`, `failed` or `invalid`, with the times, the raw answer and the outcome of each message. One run takes at most 25 messages. Failed messages are sent again with the next run.

Only one run can be active, so a second start is refused. When there is no answer, the run says why (the key, the balance, the limit of requests, a timeout, a refusal). A run is never repeated automatically, because every attempt is paid. If the server stops in the middle of a run, its next start marks the run as failed.

The rules for the model are in `App\Extraction\ExtractionInstructions`, and the format of its answer is in `AnswerSchema`. To connect another model, implement `LanguageModel` and choose it in `LanguageModelFactory`.

## API

All paths start with `/api`. A request with data is a JSON object with the type `application/json`.

| Method and path | Body | Result |
|---|---|---|
| `GET /estimate` | | lines with planned, confirmed, taken and available volume; totals without VAT: the estimate, the acts that are not cancelled, and the rest, which can be negative |
| `PATCH /estimate-lines/{id}` | `price` | 204 |
| `GET /messages` | | messages with their proposals and volume |
| `POST /imports` | file in the form field `file` | counters, conflicts, warnings about counted forwards |
| `POST /extraction-runs` | | `id` of the finished run, or null when there is nothing to extract |
| `GET /extraction-runs` | | the latest 50 runs, and how many messages are not processed yet |
| `GET /extraction-runs/{id}` | | one run with its messages |
| `POST /messages/{id}/proposals` | `qty`, `line_id` or `description`, `unit` | 201 and `id` |
| `POST /messages/{id}/no-work` | | 204 |
| `POST /proposals/{id}/confirm` | `line_id`, `qty`, `acknowledged_excess`, `separate_work`, all optional | 204 |
| `POST /proposals/{id}/accept-extra` | `description`, `unit`, `qty`, `note`, all optional | 201 and `id` |
| `POST /proposals/{id}/agree-duplicate` | | 204 |
| `POST /proposals/{id}/reject` | | 204 |
| `PATCH /confirmed-works/{id}` | as in `confirm` | 204 |
| `GET /extra-works` | | accepted extra works |
| `PATCH /extra-works/{id}` | `note`, null deletes it | 204 |
| `GET /acts`, `GET /acts/{id}` | | acts with totals; one act with its lines |
| `POST /acts` | `date_from`, `date_to`, `lines: [{line_id, qty}]` | 201 and `id` |
| `PATCH /acts/{id}` | `status` | 204 |

- **Quantities and money are strings** in both directions: `"35.5"`, `"16.87"`. A JSON number would become a float, so it is refused.
- **An unknown field is refused.** With a typo in `qty` the server would silently confirm the quantity of the model.
- **An optional field that is missing or `null` keeps the present value.** The screen must not send `null` for a field that the engineer has cleared: `confirm` would take the quantity of the proposal.
- **A refusal** always looks the same. The text is for the engineer, the code and the details are for the screen:

```json
{"error": {"code": "over_estimate", "message": "Рядок 3: понад кошторис на 25 м. Підтвердьте перевищення.", "details": {"line_no": 3, "over_by": "25"}}}
```

404 means that the record does not exist, 422 that the input is wrong, and 409 that the present state does not allow the action. After the 409 above, the engineer may repeat the request with `"acknowledged_excess": "25"`. An unexpected error is a 500 with a general text, and its details are only in the log: `docker compose logs app`.

In the list of messages, `volume` is what a proposal has now. A confirmed proposal can have none: work replaced by a correction, or an agreed duplicate. `confirm_line_id` is the line that is used when the engineer confirms without choosing one, and `unit_differs` warns that the quantity will be counted in another unit.

## Tests

```sh
docker compose run --rm --build backend-test
```

Code style and static analysis:

```sh
docker compose run --rm --build backend-test composer check
```

The tests of the screen check what exactly it sends: the visible quantity, a cleared field, the consents, the lines of an act. They run together with the type check when the image is built, so a broken screen stops `docker compose up --build`. To run them alone, with Node 22.12 or newer:

```sh
cd frontend && npm ci && npm test
```

## Stack

- Backend: PHP 8.5, Symfony 7.4, Doctrine ORM, PostgreSQL 19
- Frontend: React 19, TypeScript, Vite
- Web server: FrankenPHP, which serves the API and the built frontend from one container

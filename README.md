# Work acts

MVP for an electrical installation company. It reads a foreman's chat, proposes which estimate works were done, lets the engineer confirm them, and composes acts of completed work for the customer.

The expected behaviour is described in [openspec/specs](openspec/specs).

**Status:** the application starts, creates the database and loads the estimate. The import of the chat, the extraction of proposals, and the rules of confirming volume and of acts are implemented and tested. Claude is connected as the language model. There is no API and no screen yet.

## Run

Docker with Compose is the only requirement.

```sh
docker compose up --build
```

Open http://localhost:8080. Migrations are applied when the container starts.

The defaults are for a local run. To change the port, or to set real secrets on a server, copy `.env.example` to `.env` and edit it.

## Language model

Create a key at https://platform.claude.com and put it into `.env` in the root of the project, which Git ignores:

```
ANTHROPIC_API_KEY=...
```

`ANTHROPIC_MODEL` is optional, the default is `claude-opus-5-5`. Only the `worker` container gets the key. After a change run `docker compose up` again.

Without a key the application works, and work is added by hand. The texts of the chat, names and roles of its members, and names and units of the estimate lines are sent to Anthropic. Prices are not.

## Import a chat

Until the screen is ready, a chat export is imported from the console. The same file can be imported again: known messages are skipped.

```sh
docker compose exec app php bin/console app:import-chat data/povidomlennya.json
```

## Extract proposals

```sh
docker compose exec app php bin/console app:extract-proposals
```

The command only queues a run. The `worker` container takes it within a second, sends the messages that are not processed yet to the language model and saves its answer as proposals, which the engineer has to confirm. To watch it: `docker compose logs -f worker`.

The table `extraction_run` is the queue and the history: `queued`, `running`, then `ok`, `partial`, `failed` or `invalid`, with the times, the raw answer and the outcome of each message. One run takes at most 25 messages. Failed messages are sent again with the next run.

Only one run can be active, so a second start is refused. When there is no answer, the run says why (the key, the balance, the limit of requests, a timeout, a refusal). A run is never repeated automatically, because every attempt is paid. If the worker dies, Docker starts it again, and the interrupted run is marked as failed.

The rules for the model are in `App\Extraction\ExtractionInstructions`, and the format of its answer is in `AnswerSchema`. To connect another model, implement `LanguageModel` and choose it in `LanguageModelFactory`.

## Tests

```sh
docker compose run --rm --build backend-test
```

Code style and static analysis:

```sh
docker compose run --rm --build backend-test composer check
```

## Stack

- Backend: PHP 8.5, Symfony 7.4, Doctrine ORM, PostgreSQL 19
- Frontend: React 19, TypeScript, Vite
- Web server: FrankenPHP, which serves the API and the built frontend from one container

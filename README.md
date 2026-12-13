# Work acts

MVP for an electrical installation company. It reads a foreman's chat, proposes which estimate works were done, lets the engineer confirm them, and composes acts of completed work for the customer.

The expected behaviour is described in [openspec/specs](openspec/specs).

**Status:** the application starts, creates the database and loads the estimate. The import of the chat and the rules of confirming volume and of acts are implemented and tested. The extraction of proposals by the model, the API and the screen are not ready yet.

## Run

Docker with Compose is the only requirement.

```sh
docker compose up --build
```

Open http://localhost:8080. Migrations are applied when the container starts.

The defaults are for a local run. To change the port, or to set real secrets on a server, copy `.env.example` to `.env` and edit it.

## Import a chat

Until the screen is ready, a chat export is imported from the console. The same file can be imported again: known messages are skipped.

```sh
docker compose exec app php bin/console app:import-chat data/povidomlennya.json
```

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

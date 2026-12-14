# Instructions for coding agents

## What this is
An MVP for one engineer of an electrical installation company. Chat messages of a foreman become proposals (language model), the engineer confirms them, and confirmed volume goes into acts of completed work for the customer.

The main risk is money: volume that is lost, or volume that is billed twice. When rules conflict with convenience, the rules win.

## Where the rules live
`openspec/specs/` describes the behaviour of the MVP. Read the relevant spec before changing code.
- `message-extraction`: import of the chat and proposals from the model.
- `volume-confirmation`: decisions of the engineer, excess over the estimate.
- `completion-acts`: acts, statuses, numbers, prices and VAT.
- `engineer-api`: what the API shows, which input it accepts and how it refuses.
- `engineer-screen`: what the engineer sees and does in the browser.
- `reference-data`: loading of the estimate and the chat members at the start.

The specs may be ahead of the code: they were agreed for the whole MVP before the implementation. Each scenario gets a test together with its code.

## Workflow
Every stage is an OpenSpec change in `openspec/changes/<name>/`. The skills in `.claude/skills/` (`openspec-propose`, `openspec-apply-change`, `openspec-archive-change`) lead through the steps. They need the CLI: `npm install -g @fission-ai/openspec`, Node 22.20 or newer.
1. **Propose.** Write `proposal.md`, `design.md` with decisions and risks, `tasks.md`, and delta specs when the behaviour changes. If it does not change, set `skip_specs: true` in `.openspec.yaml`.
2. **Approve.** Show the plan, the risks and the open questions to the owner. Do not write code before the approval.
3. **Apply.** Work through `tasks.md` and tick a task only after its check passes.
4. **Archive.** After the review, run `openspec archive <name>`, which moves the delta specs into `openspec/specs/`.

If a spec is unclear or contradicts the request, ask instead of guessing. Validate with `openspec validate --all --strict`.

## Rules that must not be broken
- Only the worker asks the model. `QueueExtraction` creates a run, `ExtractProposals` works on it, and no run is repeated automatically: every attempt is paid.
- The model is asked outside of a transaction, and its answer is never trusted: statuses and references are checked again under the lock.
- The model only proposes. Confirmed volume is created only by an explicit action of the engineer.
- The server checks every rule. The UI shows its refusals and does not repeat the rules.
- Every operation that changes volume or act status runs in `EstimateTransaction`. It locks the `estimate` row before anything is read. Pass ids into a use case, not entities loaded earlier.
- A proposal and its corrections have at most one active volume, the one confirmed last. Only `VolumeLedger` writes `confirmed_work`, and only `VolumeRepository` calculates available volume.
- A question can be about work that is counted already. `VolumeLedger` needs the consent `separate_work` to add its volume to a counted line, or to add earlier work to a line that holds the volume of a question.
- Money and quantities are `numeric` in the database, `BcMath\Number` in PHP and strings in JSON and on the screen. Never `float` or a JavaScript `number`.
- The screen calculates nothing and sends exactly what it shows. A cleared quantity is sent as `""`: without the field the server takes the quantity of the model.
- A proposal may be confirmed and have no volume. Read volume from `confirmed_work`, never from the status of a proposal.
- There is no login, as the task requires. Do not make the application available from the Internet.
- Invariants that a database constraint can express also get a constraint in the migration.
- No real requests to the language model in tests.
- Secrets come only from environment variables.

## Tests
Test-first where a rule is at stake, without dogma.
- Expected results come from the spec, the task data or a manual calculation, never from the output of the code. A test fitted to existing code repeats its mistakes.
- For volume, acts, money and statuses, write the scenario test first and see it fail for the right reason. Then write the code.
- For wiring, mapping and simple UI, a test after the code is fine, or none when it would only repeat the code.
- A bug fix starts with a test that reproduces the bug.
- If a test fails, find out which side is wrong. Do not change the expected value just to make the test pass. If the spec is wrong, change the spec first.
- Check behaviour through public services and the API, not private methods or the order of calls. Replace only the language model and the clock with fakes.

## Structure
- `backend/`: Symfony 7.4, Doctrine, PHP 8.5. All routes are under `/api`.
  - `Command`, `Controller`: accept input and return output, nothing else. A controller calls one use case or one view.
  - `Http`: `Request` has a class for each body, read with `#[MapRequestPayload]`. Numbers are strings there with `DecimalString`.
    `ApiErrorListener` is the only place that writes refusals. Constraint messages are in Ukrainian and continue the phrase `Поле "qty" ...`.
    A field with a name of two words needs `#[SerializedName]`.
  - `View`: lists for the screen, plain SQL with a fixed number of queries. They repeat no rules: available volume comes from `VolumeRepository`, the line of a correction from `LineToConfirm`.
  - `Import`: file formats to objects, without the database.
  - `Extraction`: the language model behind `LanguageModel`, the request, and `AnswerParser`, which checks the answer. No database.
    `LanguageModelFactory` chooses Claude or "not connected" by the key. `AnswerSchema` and `AnswerParser` describe one format: change them together.
    `ExtractionInstructions` has general rules only. Do not quote the messages of the task there, or a check on them proves nothing.
  - `Application`: use cases. They own the transaction and call `flush()`.
  - `Volume`: confirmed volume of a line. `VolumeLedger` writes it, `LineVolume` holds its planned, confirmed, taken and available quantities. `LineToConfirm` chooses the line of a proposal when the engineer does not.
  - `Entity`, `Enum`: the domain and its rules.
  - `Repository`: queries and locks. No interfaces: there is one implementation.
  - `Rule`: `RuleViolation` is a refusal with a code and a text in Ukrainian for the engineer. `RuleCode::group()` decides between 404, 409 and 422. `Quantity` and `Money` know what fits into the database.
  - `Number`: `Decimal::parse` is the only entry for numbers from files, requests and the model.
- `frontend/`: React, TypeScript, Vite, one CSS file, no libraries of components. UI texts are in Ukrainian.
  - `api`: `client.ts` is the only place that sends requests, every problem is a `Refusal`. `types.ts` has the answers.
  - `requests.ts`: what exactly is sent. Pure functions with tests: add new bodies there, not in components.
  - `store.tsx`: the lists, read again together after every action, and `run`, which allows one action at a time.
  - `ui.tsx`: questions and refusals in the place of the click. `useVolumeAction` repeats a request with the consent.
  - `tabs`: one file for each tab. They only show and collect input. A form keeps only what the engineer has changed, the rest comes from the latest lists.
- `docker/`, `Dockerfile`, `docker-compose.yml`: one image serves the API and the built frontend with FrankenPHP. The `worker` container is the same image with `app:extraction-worker`: one worker, and the table `extraction_run` is its queue.

## Commands
- Start everything: `docker compose up --build`, then open http://localhost:8080
- Tests: `docker compose run --rm --build backend-test`
- One test: `docker compose run --rm --build backend-test sh bin/run-tests.sh --filter HealthControllerTest`
- Code style and PHPStan: `docker compose run --rm --build backend-test composer check`
- Type check, tests and build of the frontend run as part of the image build. Alone: `npm test` and `npm run build` in `frontend/`.
- Development of the screen: `npm run dev` in `frontend/`. It uses the API on port 8080. To keep the working database clean, start another project (`APP_PORT=8099 docker compose -p acts-dev up -d --build --wait`) and set `API_URL=http://localhost:8099`.

Run the tests and `composer check` before handing work over, and report what was not checked.

## Conventions
- Code, comments and commit messages are in English. Comments explain why, not what.
- Tests run against real PostgreSQL in a separate database `app_test`. Tests of the API are in `tests/Api` and extend `ApiTestCase`, which keeps all requests of a test in one transaction.

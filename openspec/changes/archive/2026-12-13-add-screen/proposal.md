# Proposal

## Why
All rules work through the API, but the engineer cannot use it: there is no screen. Without the screen the MVP cannot be given to the engineer.

## What Changes
- A screen in Ukrainian with five tabs: chat and extraction, messages with proposals, estimate, acts, extra works.
- The whole way of the engineer: upload a chat, start the extraction, decide about proposals, compose an act, lead it through its statuses, change a price.
- The screen asks the engineer when the server refuses with `over_estimate` or `forward_counted`, and repeats the request with the consent.
- Work without the model: the reason of a failure is visible, and work is added by hand.
- Tests of the code that builds requests and consents. They run when the image is built.

- The API gives one more total: the rest of the estimate in money.

The rules of the server do not change. The screen calculates nothing and has no rules of its own.

## Capabilities

### New Capabilities
- `engineer-screen`: what the engineer sees, what exactly is sent on a click, and when the screen asks again.

### Modified Capabilities
- `engineer-api`: the rest of the estimate in money.

## Impact
- `frontend/src`: the placeholder with the check of the server is replaced.
- One new development dependency: `vitest`. Nothing new in the browser.
- `Dockerfile`: the stage `frontend` also runs the tests.
- `frontend/vite.config.ts`: the address of the API for development can be changed, so that development does not touch the working database.
- `README.md`, `AGENTS.md`.
- `backend/src/View/EstimateView.php`: one new field in `GET /estimate`.
- No migration, no new endpoint.

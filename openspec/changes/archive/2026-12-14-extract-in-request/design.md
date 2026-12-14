# Design

## Context
In the main branch a request only queues a run, and a worker does it. `ExtractProposals` already asks the model without a lock and checks the messages again under the lock, so it does not matter who calls it.

## Goals / Non-Goals

**Goals:**
- One process and one container for the whole application.
- The same guarantees: one active run, no automatic repeats, no lost or doubled proposals.

**Non-Goals:**
- A change of the database, of the request to the model or of the rules of the answer.

## Decisions

**`RunExtraction` joins the existing steps:** it fails interrupted runs, creates a run and calls `ExtractProposals`. The steps themselves stay as they are.

**An advisory lock shows that a run is alive.** The request holds it while it works, and PostgreSQL releases it together with the connection. So a start that gets the lock knows that nobody works on a run that is still `running`, and marks it as failed. A start that does not get the lock is refused at once. The alternative was to call a run dead after some minutes. It would block the engineer for that time, or fail a slow run that is alive.

**The lock is not the lock of the estimate.** The engineer works while the model is answering.

**The time limit is raised only for this request**, to more than the limit of the request to the model. The limit for other requests stays.

**A closed page does not stop the run.** The request may have been paid, so its answer is saved.

**The database stays the same.** A run is still created as `queued` and started at once. Removing this state needs a migration, and then the two branches could not use one database. A run that was left queued, by the main branch or by a crash between the two steps, is done by the next start.

**The screen does not use the common lock of actions for the extraction.** Otherwise all buttons would be disabled for half a minute. It reads the lists again after a second, sees the active run and follows it as before.

## Risks / Trade-offs
- [The database stops in the middle of a run] → The run cannot be closed at once. It is shown as running until the next start of the extraction or of the server. Manual entry works meanwhile.
- [A proxy in front of the application has a shorter limit] → The screen shows that the result is unknown, and the run is finished on the server and appears in the list.
- [The web application has the key of the model] → In the main branch only the worker has it.
- [Each extraction occupies one thread of the web server] → There is one engineer and one active run.

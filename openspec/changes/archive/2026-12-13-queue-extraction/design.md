# Design

## Context
`ExtractProposals` reads messages, asks the model without a lock and saves the answer under the lock of the estimate. The table `extraction_run` keeps every run with its messages.

## Goals / Non-Goals

**Goals:**
- The engineer does not wait for the model and sees the state of every run.
- The simplest queue that does not lose a run silently.

**Non-Goals:**
- A broker, Symfony Messenger, several workers, automatic repeats, priorities, cancelling a run.
- A queue for other operations. They take milliseconds, and the engineer needs their refusals at once.

## Decisions

**The table `extraction_run` is the queue.** A run with the status `queued` is a task. The page of runs shows the same rows, so there is one source of truth. Messenger would add two packages and its own table, and the state of a task would have to be copied into the run. Its main feature, automatic repeats, is not wanted here: every attempt is paid.

**The statuses:** `queued` → `running` → `ok`, `partial`, `failed` or `invalid`. The times `started_at` and `finished_at` are added. The database checks that they match the status. The name of the model is written by the worker at the start, so the web application does not need the settings of the model.

**The worker is a console command with a loop.** Once a second it looks for a queued run, and works on it. The option `--once` works on one run and stops, for tests and checks.

**At most one run of an estimate is queued or running.** A partial unique index guarantees it, and `QueueExtraction` refuses with a text before that. So a double click and two open pages do not pay twice.

**Messages are chosen at the start of the work, not when the run is queued.** The engineer may process some of them meanwhile. If nothing is left, the run is `ok` without messages, and the model is not asked. When there is nothing to extract at the moment of the click, no run is created, as before.

**An interrupted run is marked as failed when the worker starts.** If the worker dies, Docker starts it again. There is only one worker, so a run that is still `running` at its start belongs to nobody. Its text asks to start the extraction again, and its messages stay available. The same way covers an unexpected error: the worker stops with the error in the log, and no second mechanism is needed. The run is not repeated automatically, because the answer may have been paid.

**A second worker waits.** The worker holds an advisory lock of PostgreSQL while it lives. Without it, a second worker started by mistake would mark the live run of the first one as failed. The lock disappears together with the connection.

**The worker starts after the application is healthy.** The application applies the migrations, and two containers would do it at the same time. The worker does not run the entrypoint of the image, so a restart of the worker does not touch the database schema either.

**The check of messages under the lock stays.** The engineer can still add work by hand while the model is answering.

## Risks / Trade-offs
- [The worker does not run, and the run stays `queued`] → Docker restarts it. The list shows since when the run waits, and manual entry works.
- [The worker is stopped in the middle of an answer] → The answer is lost and may be paid. The run is marked as failed, and the engineer starts it again.
- [An interrupted run does not show which messages it had sent] → They stay pending and are sent again with the next run. Saving them before the request needs one more status and one more transaction.
- [The start is delayed by up to a second] → It is not noticeable next to the answer of the model.
- [One worker for all objects] → The MVP has one object. For several, or for repeats with a delay, Messenger would be the next step, and the use case would stay the same.
- [The task says that queues are not needed] → `1-rozbir.md` names this deviation and its reason.

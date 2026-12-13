# message-extraction Delta

## ADDED Requirements

### Requirement: The extraction runs in the background
The system SHALL only queue a run when the engineer starts the extraction, and SHALL NOT make the engineer wait for the model. A run SHALL show whether it is queued, running or finished, when it was queued, started and finished, and its result.

#### Scenario: Normal run
- **WHEN** the engineer starts the extraction and the model answers after 40 seconds
- **THEN** the start returns at once, the run is queued, then running, then ok, and the proposals are saved

#### Scenario: Messages processed while the run waits
- **WHEN** the only pending message m02 gets work by hand while the run is queued
- **THEN** the model is not asked, and the run is ok without messages

### Requirement: Only one run is active
The system SHALL refuse to start an extraction of an estimate while another one is queued or running.

#### Scenario: Double click
- **WHEN** the engineer starts the extraction twice in a row
- **THEN** there is one run, the second start is refused with a text, and the model is asked once

### Requirement: An interrupted run does not stay active
The system SHALL mark a run as failed when its worker was stopped before the end, SHALL keep its messages available, and SHALL NOT repeat the run by itself.

#### Scenario: The worker is stopped
- **WHEN** the worker is killed while the model is answering, and starts again
- **THEN** the run is failed and says that it was interrupted, the messages are pending, and the engineer can start the extraction again

#### Scenario: A second worker is started
- **WHEN** a second worker starts while the first one is working on a run
- **THEN** the run stays running and is finished by the first one

### Requirement: Work during a run does not double proposals
The system SHALL create the proposals of a message once, even when the engineer processes it while a run waits for the model. It SHALL NOT block the engineer while it waits for the model.

#### Scenario: Work added by hand during a run
- **WHEN** a run has sent m02 and the engineer adds work to m02 by hand before the answer comes
- **THEN** m02 has only the proposal of the engineer, and the run shows it as skipped

#### Scenario: Confirmation during a run
- **WHEN** a run waits for the model and the engineer confirms a proposal
- **THEN** the confirmation does not wait for the model

#### Scenario: A failure does not reopen a message
- **WHEN** the engineer adds work to m02 by hand while the model is answering, and the run fails
- **THEN** m02 stays done

#### Scenario: Everything was processed meanwhile
- **WHEN** the engineer adds work to m02 by hand while the model is answering about m02 only, and the answer is readable
- **THEN** the run is marked as ok, m02 is shown in it as skipped, and m02 has only the proposal of the engineer

## MODIFIED Requirements

### Requirement: The messages of a run are visible
The system SHALL keep which messages were sent in each finished run and what happened to each: it was saved, it failed with a reason, or it was skipped because somebody had processed it meanwhile. An interrupted run SHALL have no messages: they stay available for the next run. The system SHALL NOT create a run when there is nothing to extract.

#### Scenario: Failure followed by a success
- **WHEN** a run with m02 and m03 fails and the next run succeeds
- **THEN** the failed run still shows m02 and m03

#### Scenario: Nothing to extract
- **WHEN** all messages are done and the engineer starts the extraction
- **THEN** the model is not asked, and no run is created

## REMOVED Requirements

### Requirement: Simultaneous work does not double proposals
**Reason**: Two runs can no longer work at the same time, so its scenarios with two runs are impossible.
**Migration**: "Only one run is active" covers two starts. "Work during a run does not double proposals" keeps the scenarios about the engineer.

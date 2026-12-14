## REMOVED Requirements

### Requirement: The extraction runs in the background
**Reason**: There is no queue and no worker in this variant.
**Migration**: The extraction runs in one request.

### Requirement: An interrupted run does not stay active
**Reason**: There is no worker that could mark the run when it starts.
**Migration**: An interrupted run does not block the next one.

## ADDED Requirements

### Requirement: The extraction runs in one request
The system SHALL ask the model and save its answer in the request that starts the extraction, however long the model answers within its own limit. The run SHALL be finished even when the engineer closes the page. A run SHALL show whether it is running or finished, when it was started and finished, and its result.

#### Scenario: Normal run
- **WHEN** the engineer starts the extraction and the model answers after 40 seconds
- **THEN** the run is shown as running meanwhile, the request ends with the finished run, and the proposals are saved

#### Scenario: Closed page
- **WHEN** the engineer closes the page while the model is answering
- **THEN** the answer is saved, and the run is ok

### Requirement: An interrupted run does not block the next one
The system SHALL mark a run as failed when its request ends with an unexpected error. When the request was stopped before the end, the next start of the server or of the extraction SHALL mark the run as failed. It SHALL keep the messages of the run available, and SHALL NOT repeat the run by itself.

#### Scenario: The server is stopped
- **WHEN** the server stops while the model is answering, and starts again
- **THEN** the run is failed and says that it was interrupted, and the engineer can start the extraction again

#### Scenario: Unexpected error
- **WHEN** an unexpected error happens while a run is active
- **THEN** the run is failed at once, and its messages are available

#### Scenario: A run that still works
- **WHEN** a second start comes while the first one waits for the model
- **THEN** the first run stays running and is finished normally

## MODIFIED Requirements

### Requirement: Only one run is active
The system SHALL refuse to start an extraction while another one is working.

#### Scenario: Double click
- **WHEN** the engineer starts the extraction twice in a row
- **THEN** there is one run, the second start is refused with a text, and the model is asked once

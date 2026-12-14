## MODIFIED Requirements

### Requirement: The extraction can be followed
The screen SHALL start the extraction and show the runs with their states, counters and errors, and how many messages are not processed. The engineer SHALL be able to work on other tabs while the model is answering. While a run is active, the screen SHALL ask for the runs every two seconds, and after the end it SHALL read the messages again.

#### Scenario: Normal run
- **WHEN** the engineer starts the extraction and the model answers after 40 seconds
- **THEN** the run is shown as running and finished, and the proposals appear without a reload of the page

#### Scenario: Decision during a run
- **WHEN** the engineer confirms a proposal while the model is answering
- **THEN** it is confirmed at once

#### Scenario: The page is opened during a run
- **WHEN** the engineer reloads the page while a run is active
- **THEN** the screen continues to follow it

#### Scenario: Nothing to extract
- **WHEN** all messages are processed and the engineer starts the extraction
- **THEN** the screen says that there is nothing to extract

# message-extraction Delta

## ADDED Requirements

### Requirement: The engineer closes a message without work
The system SHALL let the engineer mark a pending or failed message as having no work. The message SHALL get the result "no work" with the source engineer and SHALL NOT be sent to the model again. A processed message SHALL be refused.

#### Scenario: Failed message without work
- **WHEN** m07 is failed, the engineer marks it as "no work", and the extraction is started again
- **THEN** m07 is not sent to the model and shows "no work" with the source engineer

#### Scenario: The message is already processed
- **WHEN** m05 has three proposals from the model and the engineer marks it as "no work"
- **THEN** the system refuses, and the proposals stay

#### Scenario: Marked during a run
- **WHEN** the engineer marks m07 as "no work" while the model is answering about it
- **THEN** m07 has only the result of the engineer

#### Scenario: Wrong click
- **WHEN** m03 is marked as "no work" by mistake
- **THEN** the engineer can add 35 m of line 1 to it by hand and confirm them

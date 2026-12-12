# message-extraction Specification

## Purpose
Load a chat export and turn its messages into proposals: what was done, on which estimate line, how much, and from which message. A proposal is a guess of the language model. It never counts as done work by itself.

## Requirements

### Requirement: Import of any chat export
The system SHALL import any file in the format of `povidomlennya.json` and store the messages unchanged. A message SHALL be unique by estimate, chat and external id.

#### Scenario: The same file is imported twice
- **WHEN** a file with 20 messages is imported and then imported again
- **THEN** there are still 20 messages, and no new proposals or volume appear

### Requirement: Forwarded messages are recognised without the model
The system SHALL link a forwarded message to its original by author and sending time during the import. A linked message SHALL NOT be sent to the model.

#### Scenario: A forwarded daily report
- **WHEN** m15 is imported as a forward of m05
- **THEN** m15 is shown as a duplicate of m05 and adds no volume

#### Scenario: The original is not in the system
- **WHEN** a forwarded message refers to an original that was never imported
- **THEN** the engineer gets a question instead of a volume

### Requirement: Every processed message has a visible result
The system SHALL record for each message whether it is pending, done or failed. When a message contains no finished work, the system SHALL record that explicitly with a reason.

#### Scenario: Delivery of materials
- **WHEN** m07 says that two coils of cable were delivered
- **THEN** the result is "no work" with a reason, not an empty list

#### Scenario: Repeated extraction
- **WHEN** the extraction is started again after a partial failure
- **THEN** only pending and failed messages are sent to the model

### Requirement: Missing facts become questions
The system SHALL NOT guess a missing fact. It SHALL create a question for the engineer. A quantity that the author called approximate SHALL be marked as approximate.

#### Scenario: Cable type is missing
- **WHEN** m08 says "Протягнули кабель 45 м"
- **THEN** the engineer is asked which cable it was, and no estimate line is chosen

#### Scenario: Approximate quantity
- **WHEN** m02 says "метрів 140 десь"
- **THEN** the proposal is line 15, 140 m, marked as approximate

### Requirement: Extra works are not bound to a similar line
The system SHALL keep works that are absent from the estimate apart from estimate lines. The database SHALL reject an extra work proposal that has an estimate line.

#### Scenario: Network sockets
- **WHEN** m13 reports 4 network sockets
- **THEN** they are proposed as an extra work and not as line 6 "Встановлення розетки 220 В"

### Requirement: Model failures do not stop the work
The system SHALL validate the model response before saving proposals, SHALL keep the raw response, and SHALL show the failure to the engineer. The engineer SHALL be able to add a proposal by hand.

#### Scenario: The model is unavailable
- **WHEN** the model does not respond
- **THEN** the run is marked as failed, the messages stay available for a new attempt, and manual entry works

#### Scenario: The model returns nonsense
- **WHEN** the response is not valid JSON
- **THEN** the run is marked as invalid, the raw text is stored, and no proposals are created

### Requirement: Changed messages are reported
The system SHALL keep the stored message and report a conflict when an imported message has a known id in the same chat but a different text, author or sending time. Other messages of the file SHALL be imported.

#### Scenario: Known id with a different text
- **WHEN** m03 is stored with 35 m and a file contains m03 with 53 m together with one new message
- **THEN** the new message is imported, m03 keeps its stored text, and the engineer sees a conflict for m03

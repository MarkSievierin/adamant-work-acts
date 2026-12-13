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
The system SHALL link a forwarded message to its original by author, sending time and text during the import. A forwarded message SHALL NOT be sent to the model. If there is no such original, or there are several, the system SHALL ask the engineer.

#### Scenario: A forwarded daily report
- **WHEN** m15 is imported as a forward of m05
- **THEN** m15 is shown as a duplicate of m05 and adds no volume

#### Scenario: The original is not in the system
- **WHEN** a forwarded message refers to an original that was never imported
- **THEN** the engineer gets a question instead of a volume

#### Scenario: The original comes after the forward in the file
- **WHEN** a file lists m15 before m05
- **THEN** m15 is linked to m05

#### Scenario: The original is imported later
- **WHEN** m15 was imported without its original, and m05 is imported with the next file
- **THEN** m15 is linked to m05, and the question stays for the engineer

#### Scenario: The text differs from the original
- **WHEN** a forward names the author and the time of m05 but has another text
- **THEN** it is not linked, and the engineer gets a question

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
The system SHALL keep the stored message and report a conflict when an imported message has a known id in the same chat but a different text, author, sending time or source of a forward. Other messages of the file SHALL be imported.

#### Scenario: Known id with a different text
- **WHEN** m03 is stored with 35 m and a file contains m03 with 53 m together with one new message
- **THEN** the new message is imported, m03 keeps its stored text, and the engineer sees a conflict for m03

#### Scenario: The mark of a forward appears later
- **WHEN** m15 is stored without a source, and a new file says that it is a forward of m05
- **THEN** m15 is not changed, and the engineer sees a conflict for m15

### Requirement: An invalid chat file is refused as a whole
The system SHALL refuse a file that is not in the format of `povidomlennya.json`, SHALL name the message and the field with the error, and SHALL NOT import a part of it. An author who is not a known chat member SHALL NOT be an error.

#### Scenario: One broken message
- **WHEN** the second of three messages has no author
- **THEN** no message is imported, and the engineer sees that message 2 has no author

#### Scenario: Not a chat export
- **WHEN** the engineer imports `koshtorys.json` or a file that is not JSON
- **THEN** the file is refused with a clear text

#### Scenario: Time without an offset
- **WHEN** the sending time of a message is `2026-12-01T18:10:00`
- **THEN** the file is refused

#### Scenario: Unknown author
- **WHEN** a message is written by a person who is not in `komanda.json`
- **THEN** the message is imported

### Requirement: The result of an import is reported
The system SHALL report how many messages are new, skipped and in conflict, and how many of the new ones are forwards with and without an original. New, skipped and conflicting messages SHALL add up to the number of messages in the file.

#### Scenario: First import
- **WHEN** the 20 messages of the task are imported into an empty system
- **THEN** the result is 20 new, 0 skipped, 0 conflicts and 1 forward

#### Scenario: Second import
- **WHEN** the same file is imported again
- **THEN** the result is 0 new, 20 skipped, 0 conflicts and 0 forwards

#### Scenario: One id twice in a file
- **WHEN** a new file contains m03 with 35 m and then m03 with 53 m
- **THEN** the first one is imported and the second one is reported as a conflict

### Requirement: A late original with counted forwards is reported
The system SHALL warn the engineer when an imported message is the original of a forward that already has confirmed volume. The warning SHALL name both messages and every line and quantity that is counted.

#### Scenario: The forward was counted by hand
- **WHEN** m15 was imported without its original, 40 m of line 3 are confirmed for it, and m05 is imported
- **THEN** m05 is imported, and the result warns that line 3 with 40 m is already counted for its forward m15

#### Scenario: The forward has no volume
- **WHEN** m15 has only an unanswered question, and m05 is imported
- **THEN** there is no warning

### Requirement: The source of the result is visible
The system SHALL record for each processed message who processed it: the import, the model or the engineer. A message that is pending or failed SHALL NOT have a source. A later manual addition SHALL NOT change the source.

#### Scenario: Forward
- **WHEN** m15 is linked to m05 during the import
- **THEN** m15 is done, and its source is the import

#### Scenario: New message
- **WHEN** m03 is imported
- **THEN** m03 is pending and has no source

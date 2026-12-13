## ADDED Requirements

### Requirement: A partly usable answer is saved by messages
The system SHALL save the proposals of a message only when all of them are valid. A message with an invalid proposal, or without a result in the answer, SHALL be marked as failed with a reason, and SHALL NOT prevent other messages from being saved.

#### Scenario: One message is wrong
- **WHEN** the answer is valid for m02 and names line 99 for m03
- **THEN** the proposal of m02 is saved, m03 is failed without proposals, and the run is marked as partial

#### Scenario: One of three works is wrong
- **WHEN** the answer has three works for m05 and the quantity of one is 0
- **THEN** m05 is failed and has no proposals

#### Scenario: A message is missing in the answer
- **WHEN** the answer says nothing about m07
- **THEN** m07 is failed and is sent again with the next run

### Requirement: Invalid proposals are refused
The system SHALL refuse a proposal with an estimate line that does not exist, a quantity that is not a positive number below 1 000 000 000 with at most 3 decimal places, a unit longer than 16 characters, a text with a null byte, an empty text of a question or of an extra work, a missing reason of "no work", or a reference to an unknown proposal. The reason SHALL be a text for the engineer.

#### Scenario: Question without a text
- **WHEN** the answer has a question that consists of spaces
- **THEN** the message is failed, and no proposal is created

#### Scenario: Extra work with an estimate line
- **WHEN** the answer has an extra work with line 6
- **THEN** the message is failed, and no proposal is created

#### Scenario: Value that does not fit into the database
- **WHEN** the quantity for m03 is 1000000000, or its unit has 17 characters, or its reason has a null byte
- **THEN** m03 is failed with a reason, and the other messages of the answer are saved

### Requirement: Contradictory results are refused
The system SHALL refuse "no work" together with other proposals, two results for one message, and a reference to a "no work".

#### Scenario: Work and "no work" together
- **WHEN** the answer says for m03 both 35 m of line 1 and "no work"
- **THEN** m03 is failed, and no proposal is created

### Requirement: Messages and proposals are not mixed up
The system SHALL identify messages and proposals in a request by its own keys and not by the external id, which is unique only inside a chat. It SHALL accept a reference only to a proposal that was sent in the request or to a proposal of an earlier message saved from the same answer. A message that refers to a message which was not saved SHALL be marked as failed.

#### Scenario: The same id in two chats
- **WHEN** two chats have a message m03, with 35 m of line 1 and with 12 pieces of line 5
- **THEN** each message gets its own proposal

#### Scenario: The answer has a message that was not sent
- **WHEN** the answer has a result for a message that was not in the request
- **THEN** the result is not saved, the run says so, and its status depends only on the messages that were sent

#### Scenario: The corrected message was not saved
- **WHEN** the result for m05 is invalid and m11 corrects it
- **THEN** both messages are failed and are sent again with the next run

### Requirement: A reference stays on the proposal that was named
The system SHALL keep the reference of a correction on the proposal that the answer names, because only the later decisions of the engineer show which volume it has. The reference of a duplicate to another duplicate SHALL be moved to the proposal that the other one repeats.

#### Scenario: Correction of a duplicate that is counted later
- **WHEN** one answer has 12 pieces for m05, 20 pieces for m06 as a duplicate of it, and a correction of m06 to 10, and the engineer counts m05 and m06 and confirms the correction
- **THEN** the confirmed volume is 22 pieces

#### Scenario: Second correction of one work
- **WHEN** m05 has 40 m, and two later messages correct m05 to 35 m and to 36 m
- **THEN** after all three are confirmed the volume is 36 m

#### Scenario: Duplicate of a duplicate
- **WHEN** m13 is a duplicate of m12, and the answer names m14 a duplicate of m13
- **THEN** m14 is a duplicate of m12

### Requirement: A correction to zero becomes a question
The system SHALL turn a correction to zero into a question to the engineer that names the corrected message.

#### Scenario: The work was not done
- **WHEN** a message corrects 12 pieces from m05 to 0
- **THEN** the engineer gets a question that names m05, and the confirmed volume does not change

### Requirement: The messages of a run are visible
The system SHALL keep which messages were sent in each run and what happened to each: it was saved, it failed with a reason, or it was skipped because somebody had processed it meanwhile. The system SHALL NOT create a run when there is nothing to extract.

#### Scenario: Failure followed by a success
- **WHEN** a run with m02 and m03 fails and the next run succeeds
- **THEN** the failed run still shows m02 and m03

#### Scenario: Nothing to extract
- **WHEN** all messages are done and the engineer starts the extraction
- **THEN** the model is not asked, and no run is created

### Requirement: Simultaneous work does not double proposals
The system SHALL create the proposals of a message once, even when two runs work at the same time. It SHALL NOT block the engineer while it waits for the model.

#### Scenario: Two runs at once
- **WHEN** two runs send m02 at the same time and both get an answer
- **THEN** m02 has one proposal

#### Scenario: Confirmation during a run
- **WHEN** a run waits for the model and the engineer confirms a proposal
- **THEN** the confirmation does not wait for the model

#### Scenario: A failure after a success
- **WHEN** one run has saved m02 and another run with m02 fails
- **THEN** m02 stays done

#### Scenario: Everything was processed meanwhile
- **WHEN** the engineer adds work to m02 by hand while the model is answering about m02 only, and the answer is readable
- **THEN** the run is marked as ok, m02 is shown in it as skipped, and m02 has only the proposal of the engineer

### Requirement: Manual entry closes the message
The system SHALL treat a message as processed when the engineer adds a proposal to it by hand, and SHALL NOT send it to the model again.

#### Scenario: The model is unavailable
- **WHEN** m03 is failed, the engineer adds 35 m of line 1 by hand, and the extraction is started again
- **THEN** m03 is not sent to the model, has one proposal, and its source is the engineer

#### Scenario: The model missed one work
- **WHEN** the model has processed m05, and the engineer adds one more work by hand
- **THEN** the source of m05 is still the model, and the added proposal is shown as manual

## MODIFIED Requirements

### Requirement: Model failures do not stop the work
The system SHALL validate the model response before saving proposals, SHALL keep the raw response, and SHALL show the failure to the engineer. The engineer SHALL be able to add a proposal by hand. The application SHALL start and work when no model is connected.

#### Scenario: The model is unavailable
- **WHEN** the model does not respond
- **THEN** the run and its messages are marked as failed, the messages stay available for a new attempt, and manual entry works

#### Scenario: The model returns nonsense
- **WHEN** the response is not valid JSON
- **THEN** the run is marked as invalid, the raw text is stored, and no proposals are created

#### Scenario: The answer has broken bytes
- **WHEN** the response has a null byte or bytes that are not UTF-8
- **THEN** the run is marked as invalid, and the raw text is stored with these bytes written as `\x00` and `\xD0`

#### Scenario: No model is connected
- **WHEN** no model is connected and the engineer starts the extraction
- **THEN** the run is marked as failed and says that the model is not connected

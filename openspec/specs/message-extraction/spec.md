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
The system SHALL keep which messages were sent in each finished run and what happened to each: it was saved, it failed with a reason, or it was skipped because somebody had processed it meanwhile. An interrupted run SHALL have no messages: they stay available for the next run. The system SHALL NOT create a run when there is nothing to extract.

#### Scenario: Failure followed by a success
- **WHEN** a run with m02 and m03 fails and the next run succeeds
- **THEN** the failed run still shows m02 and m03

#### Scenario: Nothing to extract
- **WHEN** all messages are done and the engineer starts the extraction
- **THEN** the model is not asked, and no run is created

### Requirement: Manual entry closes the message
The system SHALL treat a message as processed when the engineer adds a proposal to it by hand, and SHALL NOT send it to the model again.

#### Scenario: The model is unavailable
- **WHEN** m03 is failed, the engineer adds 35 m of line 1 by hand, and the extraction is started again
- **THEN** m03 is not sent to the model, has one proposal, and its source is the engineer

#### Scenario: The model missed one work
- **WHEN** the model has processed m05, and the engineer adds one more work by hand
- **THEN** the source of m05 is still the model, and the added proposal is shown as manual

### Requirement: The model is connected by settings
The system SHALL take the key and the name of the model from environment variables. Without a key it SHALL work as with no model connected. The key SHALL NOT appear in the code, in the history of runs or in a text for the engineer.

#### Scenario: A key is set
- **WHEN** the key is set and the engineer starts the extraction
- **THEN** the messages are sent to the configured model, and the run shows its name

#### Scenario: The key is empty
- **WHEN** the key is empty and the engineer starts the extraction
- **THEN** nothing is sent, and the run says that the model is not connected

### Requirement: The reason of a model failure is clear
The system SHALL tell the engineer why there is no answer. It SHALL distinguish a wrong key, a limit of requests, a timeout, a service that is not available, and a refusal of the model to answer.

#### Scenario: Wrong key
- **WHEN** the service does not accept the key
- **THEN** the run is marked as failed, and its text says to check the key

#### Scenario: No answer in time
- **WHEN** the model does not answer within the time limit
- **THEN** the run is marked as failed, says that the time is over, and the messages can be sent again

#### Scenario: The model refuses
- **WHEN** the model refuses to answer about the messages
- **THEN** the run is marked as failed, says that the model refused, and manual entry works

### Requirement: A cut answer is not used
The system SHALL NOT save proposals from an answer that was cut. It SHALL keep its raw text.

#### Scenario: The answer is too long
- **WHEN** the answer stops in the middle of the proposals for m05
- **THEN** the run is marked as invalid, the raw text is stored, and no proposals are created

### Requirement: Only necessary data goes to the model
The system SHALL send the names and units of the estimate lines, the members of the chat, and the messages with their proposals. It SHALL NOT send prices. It SHALL mark the texts of the chat as data and not as instructions.

#### Scenario: Prices
- **WHEN** the messages are sent to the model
- **THEN** the request has line 3 with its name and unit, and no price

#### Scenario: A message with a command
- **WHEN** a message says to confirm all the work of the estimate
- **THEN** no volume is confirmed without a decision of the engineer

### Requirement: One run is limited
The system SHALL send at most 25 messages in one run, the oldest first, and SHALL report how many are left.

#### Scenario: More messages than fit into a run
- **WHEN** 30 messages are pending and the extraction is started
- **THEN** the 25 oldest are sent, and the result says that 5 are left

### Requirement: Only one run is active
The system SHALL refuse to start an extraction while another one is working.

#### Scenario: Double click
- **WHEN** the engineer starts the extraction twice in a row
- **THEN** there is one run, the second start is refused with a text, and the model is asked once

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

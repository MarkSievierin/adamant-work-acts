# message-extraction Delta

## ADDED Requirements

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

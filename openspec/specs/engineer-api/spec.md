# engineer-api Specification

## Purpose
Give the screen everything the engineer needs: exact numbers, lists that show the real volume, and a clear text for every refusal.

## Requirements

### Requirement: Every refusal has a text for the engineer
The API SHALL answer a refusal with a code, a text in Ukrainian and details. It SHALL distinguish a record that does not exist (404), wrong input (422) and a state that does not allow the action (409). An unexpected error SHALL have a general text without technical details. A refused request SHALL change nothing.

#### Scenario: Excess over the estimate
- **WHEN** line 3 has 35 m of 160 m confirmed and the engineer confirms 150 m more
- **THEN** the answer is 409 with the code `over_estimate` and `over_by` 25, and after the same request with the acknowledged excess 25 the line has 185 m

#### Scenario: Unknown proposal
- **WHEN** the engineer confirms a proposal that does not exist
- **THEN** the answer is 404 with a text

#### Scenario: Agreed act
- **WHEN** the engineer cancels an agreed act
- **THEN** the answer is 409, and the act stays agreed

#### Scenario: Unexpected error
- **WHEN** the database is not available
- **THEN** the answer has a general text and no technical details

### Requirement: Numbers are exact
The API SHALL send and accept quantities and money as decimal strings. It SHALL refuse a quantity with more than 3 decimal places, money with more than 2, and a value that cannot be stored.

#### Scenario: Too many decimal places
- **WHEN** the engineer confirms a quantity of "35.1234"
- **THEN** the answer is 422 with a text, and no volume is confirmed

#### Scenario: Too large quantity
- **WHEN** the engineer adds work with the quantity "1000000000"
- **THEN** the answer is 422 with a text

#### Scenario: A number instead of a string
- **WHEN** the quantity in the request is the JSON number 35.5
- **THEN** the answer is 422 with the name of the field

### Requirement: Unclear input is refused
The API SHALL refuse a request with an unknown field, a field of a wrong type, a unit longer than 16 characters, or a body that is not a JSON object. The text SHALL name the field.

#### Scenario: Typo in a field
- **WHEN** the engineer's request to confirm a proposal of 40 m has "qyt": "35"
- **THEN** the answer is 422, and nothing is confirmed

### Requirement: Messages are shown with their results
The API SHALL list the messages with the author and the role, the state of the extraction with the reason of a failure, and the proposals. A proposal SHALL show its kind, line, quantity, reason, source, decision, the proposal it refers to, and the volume that it has now. A proposal SHALL show the line that is used when it is confirmed without changes, and SHALL be marked when its unit differs from the unit of the line.

#### Scenario: Work replaced by a correction
- **WHEN** 40 m from m05 and then the correction to 35 m from m11 are confirmed
- **THEN** both proposals are confirmed, only m11 has volume, and it is 35 m

#### Scenario: Line of a correction
- **WHEN** m11 corrects the cable 3×2,5 from m05 and names no line
- **THEN** its line for confirmation is line 3

#### Scenario: Failed message
- **WHEN** the last run could not save m03
- **THEN** m03 is shown as failed with the reason of that run

#### Scenario: Another unit
- **WHEN** a proposal for line 3 has the unit "бухта"
- **THEN** it is marked, because line 3 is counted in "м"

### Requirement: The estimate shows volumes
The API SHALL show for each line the planned, confirmed, taken and available quantity, the excess over the estimate, and the price. It SHALL show the totals without VAT of the estimate and of the acts that are not cancelled, and the difference between them, which can be negative.

#### Scenario: Example from the task
- **WHEN** 120 m of a line are confirmed, act № 1 took 100 m, and act № 2 with 15 m is cancelled
- **THEN** the line shows 120 confirmed, 100 in acts and 20 available

#### Scenario: Rest of the estimate
- **WHEN** the estimate is 33684.17, and the only act that is not cancelled has 100 m of line 1 at 38.47
- **THEN** the rest is 29837.17

#### Scenario: More in acts than in the estimate
- **WHEN** the estimate is 33684.17, and an act takes 1000 m of line 1 at 38.47, confirmed above the estimate
- **THEN** the rest is -4785.83

### Requirement: A chat file is uploaded
The API SHALL import an uploaded file and return how many messages are new, skipped and in conflict, and the warnings about counted forwards. It SHALL refuse a request without a file and a file larger than the limit.

#### Scenario: The file of the task
- **WHEN** the engineer uploads `povidomlennya.json` twice
- **THEN** the first answer has 20 new messages, and the second one 20 skipped

#### Scenario: Too large file
- **WHEN** the engineer uploads a file of 3 MB
- **THEN** it is refused with a text that names the limit

### Requirement: Runs of the extraction are shown
The API SHALL start an extraction and answer when the run is finished. Other requests SHALL work meanwhile. It SHALL list the runs, the newest first, with the state, the model, the times, the text of an error, and how many messages were saved, failed and skipped. With the list it SHALL show how many messages are not processed yet, because one run takes at most 25. One run SHALL show its messages with their results and reasons.

#### Scenario: Run in progress
- **WHEN** the engineer starts the extraction and asks for the list before the model answers
- **THEN** the newest run is running, and has no time of the end

#### Scenario: Partial run
- **WHEN** a run saved 18 messages and m03 failed
- **THEN** the list shows 18 saved and 1 failed, and the run shows m03 with its reason

#### Scenario: The extraction is already active
- **WHEN** the engineer starts the extraction while another request works on a run
- **THEN** the answer is 409 with a text, and no run is added

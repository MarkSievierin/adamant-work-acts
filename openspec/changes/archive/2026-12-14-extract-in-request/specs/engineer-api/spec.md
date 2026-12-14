## MODIFIED Requirements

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

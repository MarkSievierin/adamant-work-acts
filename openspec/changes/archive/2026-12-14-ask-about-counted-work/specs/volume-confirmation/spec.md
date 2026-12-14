## ADDED Requirements

### Requirement: A question does not add volume to a counted line silently
The system SHALL refuse to add volume for a question, or for a correction of a question, when its estimate line already has confirmed volume. It SHALL also refuse to add work from a message that is not later than a question which already holds volume on the line. The refusal SHALL name the quantity and the messages that are already counted. The system SHALL add the volume when the engineer states that it is separate work. Other work on a counted line SHALL NOT be asked about.

#### Scenario: A correction that the model did not understand
- **WHEN** 40 m of line 3 are confirmed for m05, m11 is a question with line 3 and 35 m, and the engineer confirms it
- **THEN** the server rejects the request, names m05 and 40 m, and the confirmed volume of line 3 is 40 m

#### Scenario: Separate work
- **WHEN** the engineer repeats the request and states that it is separate work
- **THEN** the confirmed volume of line 3 is 75 m

#### Scenario: The question is confirmed first
- **WHEN** 35 m of line 3 are confirmed for the question from m11, and then the engineer confirms 40 m of line 3 from the earlier message m05
- **THEN** the server rejects the request, names m11 and 35 m, and the confirmed volume of line 3 is 35 m

#### Scenario: A correction of a rejected question
- **WHEN** 40 m of line 3 are confirmed for m05, the question from m11 is rejected, and the engineer confirms a correction of this question to 36 m
- **THEN** the server rejects the request, and the confirmed volume of line 3 is 40 m

#### Scenario: The earlier work is rejected
- **WHEN** 40 m from m05 are confirmed and then rejected, and the engineer confirms the question from m11 with 35 m
- **THEN** the confirmed volume of line 3 is 35 m

#### Scenario: Ordinary work on a counted line
- **WHEN** 40 m of line 3 are confirmed for m05 and the engineer confirms 100 m of line 3 from m14
- **THEN** the confirmed volume of line 3 is 140 m

#### Scenario: An answered question is moved to a counted line
- **WHEN** the question from m08 is confirmed on line 2 with 45 m, 40 m of line 3 are confirmed for m05, and the engineer moves the 45 m to line 3
- **THEN** the server rejects the request, and the confirmed volume of line 3 is 40 m

#### Scenario: The quantity of an answered question is changed
- **WHEN** 40 m from m05 and, as separate work, 35 m from the question m11 are confirmed, and the engineer changes 35 m to 30 m
- **THEN** the confirmed volume of line 3 is 70 m

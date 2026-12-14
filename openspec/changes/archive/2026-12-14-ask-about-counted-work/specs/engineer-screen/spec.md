## MODIFIED Requirements

### Requirement: A counted copy is asked about
The screen SHALL ask whether it is separate work when the same text is already counted from a forward or its original, and when a question is confirmed on a line that already has volume. A consent SHALL stay when the server asks the next question, and SHALL be dropped when the engineer changes the line or the quantity.

#### Scenario: Both questions in a row
- **WHEN** 35 m from the correction of m05 and 150 m from m14 are confirmed on line 3, and the engineer adds 40 m of line 3 to its forward m15 and confirms them
- **THEN** the screen asks about separate work, then about 65 m above the estimate, and after both consents line 3 has 225 m

#### Scenario: The quantity is changed after a consent
- **WHEN** the engineer agrees that it is separate work, and then changes the quantity instead of answering the second question
- **THEN** the next request has no consents

#### Scenario: Another decision is made while the question is open
- **WHEN** the screen asks about 5 m of line 2 for the correction m11, and the engineer moves m05 to line 3 before the answer
- **THEN** the question is gone, and m11 is shown with line 3

#### Scenario: A question about counted work
- **WHEN** 40 m from m05 are confirmed on line 3, and the engineer confirms the question from m11 with 35 m
- **THEN** the screen shows that 40 m from m05 are already counted and asks whether it is separate work, and without the consent line 3 has 40 m

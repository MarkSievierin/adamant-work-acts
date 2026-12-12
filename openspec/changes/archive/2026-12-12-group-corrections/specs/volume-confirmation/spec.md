## MODIFIED Requirements

### Requirement: A correction replaces the earlier quantity
The system SHALL keep at most one active volume for a proposal and all its corrections: the one confirmed last. A correction SHALL be confirmed only after the engineer has confirmed or rejected the proposal that it corrects.

#### Scenario: Foreman corrects himself
- **WHEN** 40 m from m05 are confirmed and the engineer confirms the correction to 35 m from m11
- **THEN** the confirmed volume is 35 m, not 75 m

#### Scenario: Correction before the original
- **WHEN** the proposal from m05 is still pending and the engineer confirms the correction from m11
- **THEN** the server rejects the request and asks to decide on m05 first

#### Scenario: The original was rejected
- **WHEN** the engineer rejects 40 m from m05 and then confirms the correction to 35 m from m11
- **THEN** the confirmed volume is 35 m

#### Scenario: The original is rejected after the correction
- **WHEN** the engineer confirms 40 m from m05, confirms the correction to 35 m from m11, and then rejects m05
- **THEN** the confirmed volume is still 35 m

#### Scenario: Two corrections of a rejected original
- **WHEN** m05 is rejected and the engineer confirms a correction to 35 m and then another one to 36 m
- **THEN** the confirmed volume is 36 m, not 71 m

#### Scenario: Earlier decision stays in the history
- **WHEN** a correction replaces 40 m with 35 m
- **THEN** the record of 40 m is kept with the time when it was revoked

## ADDED Requirements

### Requirement: A correction can name another line
The system SHALL use the line of a correction when it differs from the line proposed for the original. Otherwise it SHALL keep the line that the engineer has confirmed.

#### Scenario: Another cable
- **WHEN** 40 m are confirmed on line 3 as proposed, and the engineer confirms a correction to line 2 with 40 m
- **THEN** line 3 has 0 m and line 2 has 40 m

#### Scenario: The engineer has already changed the line
- **WHEN** m05 was proposed for line 2, the engineer confirmed it on line 3, and the correction changes only the quantity
- **THEN** the corrected quantity stays on line 3

### Requirement: Unclear corrections are refused
The system SHALL refuse to confirm a correction when the original was confirmed without volume, as a duplicate or an extra work. It SHALL refuse to reject a confirmed correction while its original is confirmed, because it is unclear which volume should remain.

#### Scenario: Correction of an agreed duplicate
- **WHEN** m15 was closed as a duplicate and the engineer confirms a correction of m15
- **THEN** the server rejects the request and no volume is added

#### Scenario: Rejecting a correction of confirmed work
- **WHEN** m05 and its correction m11 are confirmed and the engineer rejects m11
- **THEN** the server rejects the request, and the engineer changes the quantity instead

### Requirement: A duplicate of rejected work is not closed
The system SHALL refuse to close a duplicate when the proposal that it repeats was rejected, because the work would be lost.

#### Scenario: The first report was rejected
- **WHEN** the panel from m12 is rejected and the engineer agrees that m13 is its duplicate
- **THEN** the server rejects the request

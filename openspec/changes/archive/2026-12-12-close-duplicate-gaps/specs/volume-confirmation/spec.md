## MODIFIED Requirements

### Requirement: Duplicates add no volume
The system SHALL close a duplicate without volume when the engineer agrees with it. If the engineer disagrees, the system SHALL let the engineer count it as volume, but only after the proposal that it repeats is decided.

#### Scenario: The panel is reported twice
- **WHEN** 1 piece from m12 is confirmed and the engineer agrees that m13 is its duplicate
- **THEN** the confirmed volume of line 9 is 1

#### Scenario: Not a duplicate
- **WHEN** 12 pieces of line 5 are confirmed, and the engineer counts a proposal marked as their duplicate, with line 5 and 12 pieces
- **THEN** the confirmed volume of line 5 is 24

#### Scenario: The duplicate is counted before the original
- **WHEN** 40 m from m05 are still pending and the engineer counts its duplicate m15
- **THEN** the server rejects the request, asks to decide on m05 first, and the confirmed volume is 0

### Requirement: Unclear corrections are refused
The system SHALL refuse to confirm a correction when the original was confirmed without volume, as a duplicate or an extra work, when the original is a rejected duplicate without volume, and when the original was rejected but its duplicate holds the volume. It SHALL refuse to reject a correction that holds the volume while the original or another correction is confirmed as volume, because it is unclear which volume should remain.

#### Scenario: Correction of an agreed duplicate
- **WHEN** m15 was closed as a duplicate and the engineer confirms a correction of m15
- **THEN** the server rejects the request and no volume is added

#### Scenario: Correction of a rejected duplicate
- **WHEN** 40 m from m05 are confirmed, its duplicate m15 is rejected, and the engineer confirms a correction of m15 to 35 m
- **THEN** the server rejects the request and the confirmed volume is still 40 m

#### Scenario: The duplicate of the original is counted
- **WHEN** m05 is rejected, its duplicate m15 is counted with 40 m, and the engineer confirms the correction of m05 to 35 m
- **THEN** the server rejects the request, names m15, and the confirmed volume is still 40 m

#### Scenario: Rejecting a correction of confirmed work
- **WHEN** m05 and its correction m11 are confirmed and the engineer rejects m11
- **THEN** the server rejects the request, and the engineer changes the quantity instead

#### Scenario: Rejecting the last of two corrections
- **WHEN** m05 is rejected, corrections to 35 m and then to 36 m are confirmed, and the engineer rejects the second one
- **THEN** the server rejects the request and the confirmed volume is still 36 m

#### Scenario: Rejecting every decision of the group
- **WHEN** the engineer rejects the correction to 35 m first and the correction to 36 m after it
- **THEN** the confirmed volume is 0

#### Scenario: The correction became an extra work
- **WHEN** 4 pieces are confirmed on line 6 by mistake, their correction is accepted as an extra work, and the engineer rejects the original
- **THEN** the confirmed volume of line 6 is 0

## ADDED Requirements

### Requirement: Work with a closed duplicate is not rejected
The system SHALL refuse to reject the proposal that holds the volume while a duplicate is closed because of this work, and SHALL name the message of the duplicate. The engineer SHALL be able to reject the duplicate first.

#### Scenario: The first report is rejected after the duplicate
- **WHEN** the panel from m12 is confirmed, its duplicate m13 is closed, and the engineer rejects m12
- **THEN** the server rejects the request, names m13, and the confirmed volume of line 9 is still 1

#### Scenario: Both reports are wrong
- **WHEN** the engineer rejects m13 first and m12 after it
- **THEN** the confirmed volume of line 9 is 0

#### Scenario: The duplicate is counted as separate work
- **WHEN** 12 pieces from m05 are confirmed, its duplicate is counted with 12 pieces more, and the engineer rejects m05
- **THEN** the confirmed volume of line 5 is 12

#### Scenario: The duplicate repeats an extra work
- **WHEN** m13 is confirmed on line 6, its correction is accepted as an extra work, a duplicate of this correction is closed, and the engineer rejects m13
- **THEN** the confirmed volume of line 6 is 0

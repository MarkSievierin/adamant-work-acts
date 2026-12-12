## MODIFIED Requirements

### Requirement: Unclear corrections are refused
The system SHALL refuse to confirm a correction when the original was confirmed without volume, as a duplicate or an extra work. It SHALL refuse to reject a correction that holds the volume while the original or another correction is confirmed, because it is unclear which volume should remain.

#### Scenario: Correction of an agreed duplicate
- **WHEN** m15 was closed as a duplicate and the engineer confirms a correction of m15
- **THEN** the server rejects the request and no volume is added

#### Scenario: Rejecting a correction of confirmed work
- **WHEN** m05 and its correction m11 are confirmed and the engineer rejects m11
- **THEN** the server rejects the request, and the engineer changes the quantity instead

#### Scenario: Rejecting the last of two corrections
- **WHEN** m05 is rejected, corrections to 35 m and then to 36 m are confirmed, and the engineer rejects the second one
- **THEN** the server rejects the request and the confirmed volume is still 36 m

#### Scenario: Rejecting every decision of the group
- **WHEN** the engineer rejects the correction to 35 m first and the correction to 36 m after it
- **THEN** the confirmed volume is 0

### Requirement: A duplicate of rejected work is not closed
The system SHALL close a duplicate only after the proposal that it repeats is decided. It SHALL refuse to close the duplicate when that proposal was rejected and no correction of it holds volume, because the work would be lost.

#### Scenario: The first report was rejected
- **WHEN** the panel from m12 is rejected and the engineer agrees that m13 is its duplicate
- **THEN** the server rejects the request

#### Scenario: The first report is not decided
- **WHEN** the panel from m12 is still pending and the engineer agrees that m13 is its duplicate
- **THEN** the server rejects the request and asks to decide on m12 first

#### Scenario: The work is already counted by a correction
- **WHEN** m05 is rejected, its correction to 35 m is confirmed, and the engineer agrees with a duplicate of m05
- **THEN** the duplicate is closed and the confirmed volume is still 35 m

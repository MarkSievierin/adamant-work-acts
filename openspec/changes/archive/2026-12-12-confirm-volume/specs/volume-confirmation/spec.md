## MODIFIED Requirements

### Requirement: A correction replaces the earlier quantity
The system SHALL treat the quantity of a correction as the new total of the corrected proposal, not as an addition. A correction SHALL be confirmed only after the engineer has confirmed or rejected the proposal that it corrects. If that proposal was rejected, the correction SHALL count as volume on its own.

#### Scenario: Foreman corrects himself
- **WHEN** 40 m from m05 are confirmed and the engineer confirms the correction to 35 m from m11
- **THEN** the confirmed volume is 35 m, not 75 m

#### Scenario: Correction before the original
- **WHEN** the proposal from m05 is still pending and the engineer confirms the correction from m11
- **THEN** the server rejects the request and asks to decide on m05 first

#### Scenario: The original was rejected
- **WHEN** the engineer rejects 40 m from m05 and then confirms the correction to 35 m from m11
- **THEN** the confirmed volume is 35 m

#### Scenario: Earlier decision stays in the history
- **WHEN** a correction replaces 40 m with 35 m
- **THEN** the record of 40 m is kept with the time when it was revoked

## ADDED Requirements

### Requirement: Confirmed volume can be changed
The system SHALL let the engineer change the line or quantity of confirmed volume. The rules about the excess over the estimate and about existing acts SHALL apply to the result.

#### Scenario: Wrong cable
- **WHEN** 45 m are confirmed on line 2 and the engineer moves them to line 3
- **THEN** line 2 loses 45 m and line 3 gains 45 m

#### Scenario: Moved volume is already in an act
- **WHEN** an act that is not cancelled holds these 45 m of line 2 and the engineer moves them to line 3
- **THEN** the server rejects the change

### Requirement: A rejection is final
The system SHALL let the engineer reject a pending or a confirmed proposal. Rejecting a confirmed proposal SHALL revoke its volume. A rejected proposal SHALL NOT be confirmed later. The engineer adds the volume by hand instead.

#### Scenario: Confirmed proposal is rejected
- **WHEN** 12 pieces from m05 are confirmed, no act holds them, and the engineer rejects the proposal
- **THEN** the confirmed volume of line 5 is 0

#### Scenario: Confirming a rejected proposal
- **WHEN** the engineer confirms a proposal that was rejected
- **THEN** the server rejects the request

### Requirement: Incomplete proposals are completed by the engineer
The system SHALL NOT confirm a proposal of any kind as volume until both the estimate line and the quantity are known, from the proposal or from the engineer.

#### Scenario: Unknown cable
- **WHEN** the engineer confirms the question from m08 without an estimate line
- **THEN** the server rejects the request

#### Scenario: The engineer answers the question
- **WHEN** the engineer confirms it with line 3 and 45 m
- **THEN** the confirmed volume of line 3 grows by 45 m

### Requirement: Duplicates add no volume
The system SHALL close a duplicate without volume when the engineer agrees with it. If the engineer disagrees, the system SHALL let the engineer count it as volume.

#### Scenario: The panel is reported twice
- **WHEN** 1 piece from m12 is confirmed and the engineer agrees that m13 is its duplicate
- **THEN** the confirmed volume of line 9 is 1

#### Scenario: Not a duplicate
- **WHEN** 12 pieces of line 5 are confirmed, and the engineer counts a proposal marked as their duplicate, with line 5 and 12 pieces
- **THEN** the confirmed volume of line 5 is 24

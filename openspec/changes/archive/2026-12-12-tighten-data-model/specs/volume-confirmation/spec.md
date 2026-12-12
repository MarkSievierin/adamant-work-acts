## MODIFIED Requirements

### Requirement: A correction replaces the earlier quantity
The system SHALL treat the quantity of a correction as the new total of the corrected proposal, not as an addition. A correction SHALL be confirmed only after the proposal that it corrects.

#### Scenario: Foreman corrects himself
- **WHEN** 40 m from m05 are confirmed and the engineer confirms the correction to 35 m from m11
- **THEN** the confirmed volume is 35 m, not 75 m

#### Scenario: Correction before the original
- **WHEN** the proposal from m05 is still pending and the engineer confirms the correction from m11
- **THEN** the server rejects the request and asks to decide on m05 first

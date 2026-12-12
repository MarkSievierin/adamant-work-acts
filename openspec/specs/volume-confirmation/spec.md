# volume-confirmation Specification

## Purpose
Turn proposals into confirmed volume. Only the engineer can do it, and the server enforces it.

## Requirements

### Requirement: Only the engineer creates confirmed volume
The system SHALL count volume as done only after the engineer confirms a proposal as it is or with a corrected line or quantity. The original proposal SHALL stay unchanged. One proposal SHALL have at most one active confirmation.

#### Scenario: Rejected proposal
- **WHEN** the engineer rejects a proposal
- **THEN** the confirmed volume of its estimate line does not change

#### Scenario: Proposal confirmed twice
- **WHEN** the same proposal is confirmed for the second time
- **THEN** the server rejects the request

### Requirement: Volume above the estimate needs an explicit acknowledgement
The system SHALL report by how much the confirmed volume would exceed the estimate and SHALL require the engineer to acknowledge this amount. It SHALL NOT reduce the quantity or accept the excess silently.

#### Scenario: Cable 3×2,5 above the estimate
- **WHEN** 35 m are confirmed on line 3 with 160 m in the estimate, and the engineer confirms 150 m more without an acknowledgement
- **THEN** the server rejects the request and reports an excess of 25 m

#### Scenario: The excess is acknowledged
- **WHEN** the engineer repeats the request and acknowledges 25 m
- **THEN** 185 m are confirmed on line 3

### Requirement: A correction replaces the earlier quantity
The system SHALL treat the quantity of a correction as the new total of the corrected proposal, not as an addition. A correction SHALL be confirmed only after the proposal that it corrects.

#### Scenario: Foreman corrects himself
- **WHEN** 40 m from m05 are confirmed and the engineer confirms the correction to 35 m from m11
- **THEN** the confirmed volume is 35 m, not 75 m

#### Scenario: Correction before the original
- **WHEN** the proposal from m05 is still pending and the engineer confirms the correction from m11
- **THEN** the server rejects the request and asks to decide on m05 first

### Requirement: Confirmed volume covers existing acts
The system SHALL reject any change that makes the confirmed volume of a line smaller than the volume taken by acts that are not cancelled.

#### Scenario: Reduction below the acts
- **WHEN** 120 m are confirmed, an act holds 100 m, and the engineer reduces the confirmed volume to 90 m
- **THEN** the server rejects the change and the confirmed volume stays 120 m

### Requirement: Extra works are listed separately
The system SHALL keep accepted extra works in a separate list with an optional note. They SHALL NOT be included in acts.

#### Scenario: Motion sensors
- **WHEN** the engineer accepts 3 motion sensors from m18
- **THEN** they appear in the list of extra works, and no estimate line changes

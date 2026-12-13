## ADDED Requirements

### Requirement: An invalid act is refused as a whole
The system SHALL refuse an act when any of its lines is invalid, and SHALL NOT create a part of it. A line is invalid when its quantity is not positive, when it exceeds the available volume, or when it belongs to another estimate.

#### Scenario: One of two lines exceeds the available volume
- **WHEN** an act takes 10 m of line 1 with 35 m available and 61 m of line 2 with 60 m available
- **THEN** no act is created, and the server names line 2 and the available 60 m

#### Scenario: The same line twice
- **WHEN** 20 m of line 1 are available and the act lists line 1 twice with 20 m each
- **THEN** no act is created, and the server names line 1

#### Scenario: Period backwards
- **WHEN** the period ends before it starts
- **THEN** no act is created

#### Scenario: Nothing is taken
- **WHEN** the engineer takes nothing from any line
- **THEN** no act is created

### Requirement: Periods of acts may overlap
The system SHALL treat the period as information for the customer. It SHALL accept an act whose period overlaps with another act.

#### Scenario: Forgotten volume
- **WHEN** volume from the period of act 1 was confirmed after act 1 was agreed
- **THEN** act 2 with the same period can take it

### Requirement: The engineer changes the price of a line
The system SHALL let the engineer set a new price of an estimate line, zero or more, with at most 2 decimal places.

#### Scenario: Too many decimal places
- **WHEN** the engineer sets the price 48.005
- **THEN** the server rejects the price

# completion-acts Specification

## Purpose
Compose acts of completed work from confirmed volume and lead them through their statuses, so that the same volume is never billed twice.

## Requirements

### Requirement: An act takes only available volume
The system SHALL calculate the available volume of a line as confirmed volume minus volume in acts that are not cancelled. The act period SHALL NOT affect availability. An act SHALL have at least one line.

#### Scenario: Example from the task
- **WHEN** 120 m are confirmed, act 1 with 100 m is agreed, and act 2 takes 15 m
- **THEN** 5 m are available, and after act 2 is cancelled 20 m are available again

#### Scenario: More than available
- **WHEN** 20 m are available and the engineer puts 21 m into an act
- **THEN** the server rejects the act

### Requirement: Simultaneous acts cannot share volume
The system SHALL serialise all operations that change volume or act status within one estimate.

#### Scenario: Two acts at the same time
- **WHEN** 20 m are available and two requests create an act with 20 m at the same time
- **THEN** exactly one act is created

### Requirement: Act lifecycle
The system SHALL allow only these transitions: draft to sent, draft to cancelled, sent to agreed, sent to cancelled. The lines of an act SHALL NOT be edited after creation. A wrong draft is cancelled and composed again.

#### Scenario: Agreed act is final
- **WHEN** the engineer tries to cancel an agreed act
- **THEN** the server rejects the request and the act does not change

### Requirement: Act numbers are never reused
The system SHALL give every act the next number within its estimate, including after a cancellation.

#### Scenario: Number after a cancelled act
- **WHEN** act 2 is cancelled and a new act is created
- **THEN** the new act has number 3

### Requirement: Act keeps its own prices
The system SHALL copy the name, unit and price of each line and the VAT rate into the act when it is created.

#### Scenario: Price changes after the draft
- **WHEN** a draft has line 6 at 45.19 and the engineer changes the price to 48.00
- **THEN** the draft keeps 45.19 and a new act takes 48.00

### Requirement: Amounts are rounded once per line and VAT once per act
The system SHALL round each line amount to kopecks, half up, sum the lines, and calculate VAT once from that sum. It SHALL NOT use floating point numbers for money.

#### Scenario: VAT is not summed by lines
- **WHEN** an act has 1 m of line 1 at 38.47 and 1 m of line 3 at 16.87
- **THEN** the total without VAT is 55.34 and VAT is 11.07, not 11.06

#### Scenario: Act from the example file
- **WHEN** the lines from `pryklad-aktu.json` are calculated
- **THEN** the totals are 3468.95 without VAT, 693.79 VAT and 4162.74 with VAT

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

### Requirement: An act that cannot be stored is refused
The system SHALL refuse a price and a total of an act that do not fit into the database, with a text for the engineer.

#### Scenario: Too large total
- **WHEN** 999999999 pieces at 1850.00 are taken into an act
- **THEN** the act is refused with a text, and no number is used

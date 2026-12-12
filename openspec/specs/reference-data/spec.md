# reference-data Specification

## Purpose

Provide the estimate of the object and the list of chat members, which the rest of the system refers to.

## Requirements

### Requirement: The estimate is loaded once
The system SHALL load the estimate from a file in the format of `koshtorys.json` when the application starts. An object SHALL have one estimate. A repeated load SHALL NOT change an estimate that is already in the system.

#### Scenario: First start
- **WHEN** the application starts with an empty database
- **THEN** the estimate has 15 lines with a total of 33684.17 without VAT

#### Scenario: Restart after a price change
- **WHEN** the engineer changes the price of line 6 to 48.00 and the application restarts
- **THEN** the price of line 6 is still 48.00

### Requirement: Chat members are kept up to date
The system SHALL load the name and role of each chat member from a file in the format of `komanda.json`, and SHALL update them on a repeated load.

#### Scenario: Role changed in the file
- **WHEN** the role of a member changes in the file and the application restarts
- **THEN** the system shows the new role

### Requirement: An invalid estimate is refused
The system SHALL refuse an estimate without lines, and an estimate with a number that has more decimal places than the system stores: 2 for a price, 3 for a quantity and 4 for the VAT rate. It SHALL NOT round such a number silently.

#### Scenario: Estimate without lines
- **WHEN** the estimate file has no lines
- **THEN** the application does not start and no estimate is saved

#### Scenario: Price with three decimal places
- **WHEN** the price of a line is 38.475
- **THEN** the application does not start and no estimate is saved

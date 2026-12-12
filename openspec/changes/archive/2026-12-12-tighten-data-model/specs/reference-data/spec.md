## ADDED Requirements

### Requirement: An invalid estimate is refused
The system SHALL refuse an estimate without lines, and an estimate with a number that has more decimal places than the system stores: 2 for a price, 3 for a quantity and 4 for the VAT rate. It SHALL NOT round such a number silently.

#### Scenario: Estimate without lines
- **WHEN** the estimate file has no lines
- **THEN** the application does not start and no estimate is saved

#### Scenario: Price with three decimal places
- **WHEN** the price of a line is 38.475
- **THEN** the application does not start and no estimate is saved

# completion-acts Delta

## ADDED Requirements

### Requirement: An act that cannot be stored is refused
The system SHALL refuse a price and a total of an act that do not fit into the database, with a text for the engineer.

#### Scenario: Too large total
- **WHEN** 999999999 pieces at 1850.00 are taken into an act
- **THEN** the act is refused with a text, and no number is used

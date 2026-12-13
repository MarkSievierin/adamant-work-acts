# engineer-api Specification

## MODIFIED Requirements

### Requirement: The estimate shows volumes
The API SHALL show for each line the planned, confirmed, taken and available quantity, the excess over the estimate, and the price. It SHALL show the totals without VAT of the estimate and of the acts that are not cancelled, and the difference between them, which can be negative.

#### Scenario: Example from the task
- **WHEN** 120 m of a line are confirmed, act № 1 took 100 m, and act № 2 with 15 m is cancelled
- **THEN** the line shows 120 confirmed, 100 in acts and 20 available

#### Scenario: Rest of the estimate
- **WHEN** the estimate is 33684.17, and the only act that is not cancelled has 100 m of line 1 at 38.47
- **THEN** the rest is 29837.17

#### Scenario: More in acts than in the estimate
- **WHEN** the estimate is 33684.17, and an act takes 1000 m of line 1 at 38.47, confirmed above the estimate
- **THEN** the rest is -4785.83

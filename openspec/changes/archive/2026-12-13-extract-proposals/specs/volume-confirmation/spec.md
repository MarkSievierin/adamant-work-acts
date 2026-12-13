## ADDED Requirements

### Requirement: A correction of a correction is refused
The system SHALL refuse to confirm a correction of another correction, and a correction of a "correction to zero" that has no volume of its own. It SHALL ask the engineer to change the confirmed quantity instead.

#### Scenario: Correction of a correction
- **WHEN** 40 m from m05 are corrected to 35 m by m11, both are confirmed, and the engineer confirms a correction of m11 to 36 m
- **THEN** the server rejects the request, and the confirmed volume is still 35 m

#### Scenario: Correction of a correction to zero
- **WHEN** 40 m from m05 are confirmed, the question about m11, which corrects them to 0, is rejected, and the engineer confirms a correction of m11 to 10 m
- **THEN** the server rejects the request, and the confirmed volume is still 40 m

#### Scenario: The question was answered with other work
- **WHEN** 12 pieces of line 5 are confirmed, the question about their correction to 0 is answered with 5 pieces of line 6, and the engineer confirms a correction of this answer to 4
- **THEN** the confirmed volume is 12 pieces on line 5 and 4 pieces on line 6

### Requirement: Duplicates are found through a chain of corrections
The system SHALL treat a duplicate of any correction, correction to zero or duplicate of a work as a duplicate of this work, however long the chain is. The rules about counted and closed duplicates SHALL apply to it.

#### Scenario: Duplicate of a second correction is counted
- **WHEN** m01 has 40 m, m02 corrects it to 35 m, m03 corrects m02 to 36 m, m04 repeats m03, the engineer rejects m01 and m03, counts m04 with 36 m, and confirms m02
- **THEN** the server rejects the last request, names m04, and the confirmed volume is 36 m

#### Scenario: Duplicate of a second correction is closed
- **WHEN** in the same chat the engineer rejects m01, confirms m02 with 35 m, rejects m03, agrees that m04 is a duplicate, and rejects m02
- **THEN** the server rejects the last request, names m04, and the confirmed volume is 35 m

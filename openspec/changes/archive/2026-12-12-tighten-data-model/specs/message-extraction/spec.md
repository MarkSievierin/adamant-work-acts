## ADDED Requirements

### Requirement: Changed messages are reported
The system SHALL keep the stored message and report a conflict when an imported message has a known id in the same chat but a different text, author or sending time. Other messages of the file SHALL be imported.

#### Scenario: Known id with a different text
- **WHEN** m03 is stored with 35 m and a file contains m03 with 53 m together with one new message
- **THEN** the new message is imported, m03 keeps its stored text, and the engineer sees a conflict for m03

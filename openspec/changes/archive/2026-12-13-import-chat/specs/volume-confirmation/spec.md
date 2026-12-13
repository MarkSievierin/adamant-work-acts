## ADDED Requirements

### Requirement: A forward and its original are not counted twice silently
The system SHALL refuse to add volume for a message when the same estimate line already has confirmed volume from its original, from its forward, or from another forward of the same original. The refusal SHALL name the message and the quantity that are already counted. The system SHALL add the volume when the engineer states that it is separate work.

#### Scenario: The forward is counted first
- **WHEN** 40 m of line 3 are confirmed for the forward m15, and the engineer confirms 40 m of line 3 from its original m05
- **THEN** the server rejects the request, names m15 and 40 m, and the confirmed volume of line 3 is 40 m

#### Scenario: The original is counted first
- **WHEN** 40 m of line 3 are confirmed for m05, and the engineer adds 40 m of line 3 to m15 by hand and confirms them
- **THEN** the server rejects the request, names m05 and 40 m, and the confirmed volume of line 3 is 40 m

#### Scenario: Separate work
- **WHEN** the engineer repeats the request and states that it is separate work
- **THEN** the confirmed volume of line 3 is 80 m

#### Scenario: Another line
- **WHEN** only 40 m of line 3 are confirmed for m15, and the engineer confirms 60 m of line 2 from m05
- **THEN** the confirmed volume of line 2 is 60 m

#### Scenario: Volume is moved to the line of the forward
- **WHEN** 40 m of line 3 are confirmed for m15, 40 m of line 2 are confirmed for m05, and the engineer moves the second volume to line 3
- **THEN** the server rejects the request, and the confirmed volume of line 3 is 40 m

#### Scenario: Correction of a rejected original
- **WHEN** 40 m of line 3 are confirmed for m15, m05 is rejected, and the engineer confirms the correction of m05 to 35 m
- **THEN** the server rejects the request, and the confirmed volume of line 3 is 40 m

### Requirement: Copies of a message are found without a link
The system SHALL treat a forward and any message with the same text, first author and time as copies, also when the original is not in the system. Volume of a correction SHALL belong to both the correcting and the corrected message.

#### Scenario: Two forwards of an unknown original
- **WHEN** m15 and m16 forward the same message, which was never imported, and the engineer answers both questions with 40 m of line 3
- **THEN** the server rejects the second request, names m15, and the confirmed volume of line 3 is 40 m

#### Scenario: Forward of a correction
- **WHEN** m05 is corrected to 35 m by m11, and the engineer adds 35 m of line 3 to m16, a forward of m11, and confirms them
- **THEN** the server rejects the request, names m11, and the confirmed volume of line 3 is 35 m

#### Scenario: The correction is confirmed after its forward
- **WHEN** 40 m are confirmed for m05 and 35 m for m16, a forward of m11, and the engineer confirms the correction from m11
- **THEN** the server rejects the request and names m16

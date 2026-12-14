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
The system SHALL keep at most one active volume for a proposal and all its corrections: the one confirmed last. A correction SHALL be confirmed only after the engineer has confirmed or rejected the proposal that it corrects.

#### Scenario: Foreman corrects himself
- **WHEN** 40 m from m05 are confirmed and the engineer confirms the correction to 35 m from m11
- **THEN** the confirmed volume is 35 m, not 75 m

#### Scenario: Correction before the original
- **WHEN** the proposal from m05 is still pending and the engineer confirms the correction from m11
- **THEN** the server rejects the request and asks to decide on m05 first

#### Scenario: The original was rejected
- **WHEN** the engineer rejects 40 m from m05 and then confirms the correction to 35 m from m11
- **THEN** the confirmed volume is 35 m

#### Scenario: The original is rejected after the correction
- **WHEN** the engineer confirms 40 m from m05, confirms the correction to 35 m from m11, and then rejects m05
- **THEN** the confirmed volume is still 35 m

#### Scenario: Two corrections of a rejected original
- **WHEN** m05 is rejected and the engineer confirms a correction to 35 m and then another one to 36 m
- **THEN** the confirmed volume is 36 m, not 71 m

#### Scenario: Earlier decision stays in the history
- **WHEN** a correction replaces 40 m with 35 m
- **THEN** the record of 40 m is kept with the time when it was revoked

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

### Requirement: Confirmed volume can be changed
The system SHALL let the engineer change the line or quantity of confirmed volume. The rules about the excess over the estimate and about existing acts SHALL apply to the result.

#### Scenario: Wrong cable
- **WHEN** 45 m are confirmed on line 2 and the engineer moves them to line 3
- **THEN** line 2 loses 45 m and line 3 gains 45 m

#### Scenario: Moved volume is already in an act
- **WHEN** an act that is not cancelled holds these 45 m of line 2 and the engineer moves them to line 3
- **THEN** the server rejects the change

### Requirement: A rejection is final
The system SHALL let the engineer reject a pending or a confirmed proposal. Rejecting a confirmed proposal SHALL revoke its volume. A rejected proposal SHALL NOT be confirmed later. The engineer adds the volume by hand instead.

#### Scenario: Confirmed proposal is rejected
- **WHEN** 12 pieces from m05 are confirmed, no act holds them, and the engineer rejects the proposal
- **THEN** the confirmed volume of line 5 is 0

#### Scenario: Confirming a rejected proposal
- **WHEN** the engineer confirms a proposal that was rejected
- **THEN** the server rejects the request

### Requirement: Incomplete proposals are completed by the engineer
The system SHALL NOT confirm a proposal of any kind as volume until both the estimate line and the quantity are known, from the proposal or from the engineer.

#### Scenario: Unknown cable
- **WHEN** the engineer confirms the question from m08 without an estimate line
- **THEN** the server rejects the request

#### Scenario: The engineer answers the question
- **WHEN** the engineer confirms it with line 3 and 45 m
- **THEN** the confirmed volume of line 3 grows by 45 m

### Requirement: Duplicates add no volume
The system SHALL close a duplicate without volume when the engineer agrees with it. If the engineer disagrees, the system SHALL let the engineer count it as volume, but only after the proposal that it repeats is decided.

#### Scenario: The panel is reported twice
- **WHEN** 1 piece from m12 is confirmed and the engineer agrees that m13 is its duplicate
- **THEN** the confirmed volume of line 9 is 1

#### Scenario: Not a duplicate
- **WHEN** 12 pieces of line 5 are confirmed, and the engineer counts a proposal marked as their duplicate, with line 5 and 12 pieces
- **THEN** the confirmed volume of line 5 is 24

#### Scenario: The duplicate is counted before the original
- **WHEN** 40 m from m05 are still pending and the engineer counts its duplicate m15
- **THEN** the server rejects the request, asks to decide on m05 first, and the confirmed volume is 0

### Requirement: A correction can name another line
The system SHALL use the line of a correction when it differs from the line proposed for the original. Otherwise it SHALL keep the line that the engineer has confirmed.

#### Scenario: Another cable
- **WHEN** 40 m are confirmed on line 3 as proposed, and the engineer confirms a correction to line 2 with 40 m
- **THEN** line 3 has 0 m and line 2 has 40 m

#### Scenario: The engineer has already changed the line
- **WHEN** m05 was proposed for line 2, the engineer confirmed it on line 3, and the correction changes only the quantity
- **THEN** the corrected quantity stays on line 3

### Requirement: Unclear corrections are refused
The system SHALL refuse to confirm a correction when the original was confirmed without volume, as a duplicate or an extra work, when the original is a rejected duplicate without volume, and when the original was rejected but its duplicate holds the volume. It SHALL refuse to reject a correction that holds the volume while the original or another correction is confirmed as volume, because it is unclear which volume should remain.

#### Scenario: Correction of an agreed duplicate
- **WHEN** m15 was closed as a duplicate and the engineer confirms a correction of m15
- **THEN** the server rejects the request and no volume is added

#### Scenario: Correction of a rejected duplicate
- **WHEN** 40 m from m05 are confirmed, its duplicate m15 is rejected, and the engineer confirms a correction of m15 to 35 m
- **THEN** the server rejects the request and the confirmed volume is still 40 m

#### Scenario: The duplicate of the original is counted
- **WHEN** m05 is rejected, its duplicate m15 is counted with 40 m, and the engineer confirms the correction of m05 to 35 m
- **THEN** the server rejects the request, names m15, and the confirmed volume is still 40 m

#### Scenario: Rejecting a correction of confirmed work
- **WHEN** m05 and its correction m11 are confirmed and the engineer rejects m11
- **THEN** the server rejects the request, and the engineer changes the quantity instead

#### Scenario: Rejecting the last of two corrections
- **WHEN** m05 is rejected, corrections to 35 m and then to 36 m are confirmed, and the engineer rejects the second one
- **THEN** the server rejects the request and the confirmed volume is still 36 m

#### Scenario: Rejecting every decision of the group
- **WHEN** the engineer rejects the correction to 35 m first and the correction to 36 m after it
- **THEN** the confirmed volume is 0

#### Scenario: The correction became an extra work
- **WHEN** 4 pieces are confirmed on line 6 by mistake, their correction is accepted as an extra work, and the engineer rejects the original
- **THEN** the confirmed volume of line 6 is 0

### Requirement: A duplicate of rejected work is not closed
The system SHALL close a duplicate only after the proposal that it repeats is decided. It SHALL refuse to close the duplicate when that proposal was rejected and no correction of it holds volume, because the work would be lost.

#### Scenario: The first report was rejected
- **WHEN** the panel from m12 is rejected and the engineer agrees that m13 is its duplicate
- **THEN** the server rejects the request

#### Scenario: The first report is not decided
- **WHEN** the panel from m12 is still pending and the engineer agrees that m13 is its duplicate
- **THEN** the server rejects the request and asks to decide on m12 first

#### Scenario: The work is already counted by a correction
- **WHEN** m05 is rejected, its correction to 35 m is confirmed, and the engineer agrees with a duplicate of m05
- **THEN** the duplicate is closed and the confirmed volume is still 35 m

### Requirement: Work with a closed duplicate is not rejected
The system SHALL refuse to reject the proposal that holds the volume while a duplicate is closed because of this work, and SHALL name the message of the duplicate. The engineer SHALL be able to reject the duplicate first.

#### Scenario: The first report is rejected after the duplicate
- **WHEN** the panel from m12 is confirmed, its duplicate m13 is closed, and the engineer rejects m12
- **THEN** the server rejects the request, names m13, and the confirmed volume of line 9 is still 1

#### Scenario: Both reports are wrong
- **WHEN** the engineer rejects m13 first and m12 after it
- **THEN** the confirmed volume of line 9 is 0

#### Scenario: The duplicate is counted as separate work
- **WHEN** 12 pieces from m05 are confirmed, its duplicate is counted with 12 pieces more, and the engineer rejects m05
- **THEN** the confirmed volume of line 5 is 12

#### Scenario: The duplicate repeats an extra work
- **WHEN** m13 is confirmed on line 6, its correction is accepted as an extra work, a duplicate of this correction is closed, and the engineer rejects m13
- **THEN** the confirmed volume of line 6 is 0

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

### Requirement: A question does not add volume to a counted line silently
The system SHALL refuse to add volume for a question, or for a correction of a question, when its estimate line already has confirmed volume. It SHALL also refuse to add work from a message that is not later than a question which already holds volume on the line. The refusal SHALL name the quantity and the messages that are already counted. The system SHALL add the volume when the engineer states that it is separate work. Other work on a counted line SHALL NOT be asked about.

#### Scenario: A correction that the model did not understand
- **WHEN** 40 m of line 3 are confirmed for m05, m11 is a question with line 3 and 35 m, and the engineer confirms it
- **THEN** the server rejects the request, names m05 and 40 m, and the confirmed volume of line 3 is 40 m

#### Scenario: Separate work
- **WHEN** the engineer repeats the request and states that it is separate work
- **THEN** the confirmed volume of line 3 is 75 m

#### Scenario: The question is confirmed first
- **WHEN** 35 m of line 3 are confirmed for the question from m11, and then the engineer confirms 40 m of line 3 from the earlier message m05
- **THEN** the server rejects the request, names m11 and 35 m, and the confirmed volume of line 3 is 35 m

#### Scenario: A correction of a rejected question
- **WHEN** 40 m of line 3 are confirmed for m05, the question from m11 is rejected, and the engineer confirms a correction of this question to 36 m
- **THEN** the server rejects the request, and the confirmed volume of line 3 is 40 m

#### Scenario: The earlier work is rejected
- **WHEN** 40 m from m05 are confirmed and then rejected, and the engineer confirms the question from m11 with 35 m
- **THEN** the confirmed volume of line 3 is 35 m

#### Scenario: Ordinary work on a counted line
- **WHEN** 40 m of line 3 are confirmed for m05 and the engineer confirms 100 m of line 3 from m14
- **THEN** the confirmed volume of line 3 is 140 m

#### Scenario: An answered question is moved to a counted line
- **WHEN** the question from m08 is confirmed on line 2 with 45 m, 40 m of line 3 are confirmed for m05, and the engineer moves the 45 m to line 3
- **THEN** the server rejects the request, and the confirmed volume of line 3 is 40 m

#### Scenario: The quantity of an answered question is changed
- **WHEN** 40 m from m05 and, as separate work, 35 m from the question m11 are confirmed, and the engineer changes 35 m to 30 m
- **THEN** the confirmed volume of line 3 is 70 m

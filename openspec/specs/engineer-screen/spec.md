# engineer-screen Specification

## Purpose

Let the engineer do the whole work in the browser, from a chat file to an agreed act, and never confirm or bill something that the screen did not show.

## Requirements

### Requirement: The engineer confirms what the screen shows
The screen SHALL send the line and the quantity that the engineer sees when a proposal is confirmed or confirmed volume is changed. It SHALL NOT leave out a quantity that the engineer has cleared.

#### Scenario: Confirmed as it is
- **WHEN** m05 is shown with line 3 and 40 m, and the engineer presses "Підтвердити"
- **THEN** the request has line 3 and "40"

#### Scenario: The quantity is cleared
- **WHEN** the engineer opens the proposal of 40 m, clears the quantity and confirms
- **THEN** nothing is confirmed, and the engineer sees that the quantity is wrong

#### Scenario: The line of a correction has changed
- **WHEN** m05 was proposed for line 2, the engineer confirms it on line 3, and then confirms the correction m11 without touching its line
- **THEN** the request for m11 has line 3

### Requirement: Excess over the estimate is asked about
The screen SHALL show by how much the volume exceeds the estimate and SHALL repeat the request with this amount only after the engineer agrees.

#### Scenario: Cable above the estimate
- **WHEN** line 3 has 35 m of 160 m confirmed, and the engineer confirms 150 m from m14
- **THEN** the screen asks about 25 m above the estimate, and after the consent line 3 has 185 m

#### Scenario: The engineer does not agree
- **WHEN** the engineer closes the question
- **THEN** nothing is confirmed, and the proposal waits for a decision

#### Scenario: The excess has changed
- **WHEN** the engineer agrees to 25 m, but the excess is 30 m by now
- **THEN** the screen asks again about 30 m

### Requirement: A counted copy is asked about
The screen SHALL ask whether it is separate work when the same text is already counted from a forward or its original, and when a question is confirmed on a line that already has volume. A consent SHALL stay when the server asks the next question, and SHALL be dropped when the engineer changes the line or the quantity.

#### Scenario: Both questions in a row
- **WHEN** 35 m from the correction of m05 and 150 m from m14 are confirmed on line 3, and the engineer adds 40 m of line 3 to its forward m15 and confirms them
- **THEN** the screen asks about separate work, then about 65 m above the estimate, and after both consents line 3 has 225 m

#### Scenario: The quantity is changed after a consent
- **WHEN** the engineer agrees that it is separate work, and then changes the quantity instead of answering the second question
- **THEN** the next request has no consents

#### Scenario: Another decision is made while the question is open
- **WHEN** the screen asks about 5 m of line 2 for the correction m11, and the engineer moves m05 to line 3 before the answer
- **THEN** the question is gone, and m11 is shown with line 3

#### Scenario: A question about counted work
- **WHEN** 40 m from m05 are confirmed on line 3, and the engineer confirms the question from m11 with 35 m
- **THEN** the screen shows that 40 m from m05 are already counted and asks whether it is separate work, and without the consent line 3 has 40 m

### Requirement: Every refusal is visible
The screen SHALL show the text of the server as it is, next to the action that was refused. When the server does not answer or answers without a text, the screen SHALL say so.

#### Scenario: Correction before the original
- **WHEN** the engineer confirms m11 while m05 is pending
- **THEN** the text of the server is shown at m11

#### Scenario: The server is stopped
- **WHEN** the engineer confirms a proposal and there is no connection
- **THEN** the screen says that the server does not answer and that the result is unknown

#### Scenario: Wrong quantity in an act
- **WHEN** the engineer takes "1.2345" from line 3 into an act
- **THEN** no act is created, and line 3 is marked

### Requirement: One click is one action
The screen SHALL disable its actions while a request is being executed and until the lists are read again.

#### Scenario: Double click
- **WHEN** the engineer clicks twice on the button that adds work by hand
- **THEN** the message gets one proposal

### Requirement: The lists are fresh after an action
The screen SHALL read the lists again after every action, also after a refused one. When they cannot be read, it SHALL say that the data may be old.

#### Scenario: Confirmed proposal
- **WHEN** 35 m of line 1 are confirmed
- **THEN** the estimate and the form of an act show 35 m available without a reload of the page

#### Scenario: Decided in another window
- **WHEN** the engineer confirms a proposal that was rejected in another window
- **THEN** the refusal is shown, and the proposal is shown as rejected

### Requirement: A chat file is uploaded on the screen
The screen SHALL show how many messages are new, skipped and in conflict, the stored and the received text of each conflict, and the warnings about counted forwards.

#### Scenario: The file of the task
- **WHEN** the engineer uploads `povidomlennya.json` twice
- **THEN** the screen shows 20 new messages, and then 0 new and 20 skipped

#### Scenario: Known id with another text
- **WHEN** m03 is stored with 35 m, and the file has m03 with 53 m
- **THEN** the screen shows both texts

#### Scenario: Only a line break differs
- **WHEN** the stored and the received text of m05 differ only in a line break
- **THEN** the break is visible in the received text

#### Scenario: The same id in two chats
- **WHEN** m03 is in conflict in two chats
- **THEN** each conflict names its chat

### Requirement: The extraction can be followed
The screen SHALL start the extraction and show the runs with their states, counters and errors, and how many messages are not processed. While a run is active, it SHALL ask for the runs every two seconds, and after the end it SHALL read the messages again.

#### Scenario: Normal run
- **WHEN** the engineer starts the extraction and the model answers after 40 seconds
- **THEN** the run is shown as queued, running and finished, and the proposals appear without a reload of the page

#### Scenario: The page is opened during a run
- **WHEN** the engineer reloads the page while a run is active
- **THEN** the screen continues to follow it

#### Scenario: Nothing to extract
- **WHEN** all messages are processed and the engineer starts the extraction
- **THEN** the screen says that there is nothing to extract

### Requirement: The engineer works without the model
The screen SHALL show why there is no answer of the model. It SHALL let the engineer add work or an extra work to any message by hand, and close a message that is not processed as having no work.

#### Scenario: No key
- **WHEN** no model is connected and the engineer starts the extraction
- **THEN** the run is shown as failed with the reason, and the engineer adds 35 m of line 1 to m03 and confirms them

### Requirement: Messages are shown with proposals and decisions
The screen SHALL show each message with its author, time and text, and each proposal with its line, quantity, source, reason and decision. It SHALL mark an approximate quantity, a question, a unit that differs from the unit of the line, and the message that a proposal refers to. It SHALL show the volume that a proposal has now.

#### Scenario: Work replaced by a correction
- **WHEN** 40 m from m05 and then the correction to 35 m from m11 are confirmed
- **THEN** m11 is shown with 35 m, and m05 as confirmed and without volume now

#### Scenario: Forward
- **WHEN** m15 is a forward of m05
- **THEN** m15 is shown as a forward of m05, and work can be added to it by hand

### Requirement: Waiting messages are shown first
The screen SHALL show by default only messages that are not processed or have a proposal without a decision, and SHALL let the engineer show all of them. A message that was decided SHALL stay in view until the filter is switched or the page is reloaded.

#### Scenario: Decided message stays
- **WHEN** the engineer confirms the only proposal of m03
- **THEN** m03 stays in the list as confirmed, and its volume can be changed at once

#### Scenario: Message without work
- **WHEN** m07 has the result "no work" and the page is opened
- **THEN** m07 is not shown until the engineer asks for all messages

### Requirement: The unit of the message stays visible
The screen SHALL warn when the unit of a proposal differs from the unit of the line that the engineer has chosen, before the confirmation.

#### Scenario: Kilometres
- **WHEN** a question has 0.2 "км" and the engineer chooses line 2, which is counted in "м"
- **THEN** the screen warns about the units before anything is confirmed

### Requirement: The engineer decides about a proposal
The screen SHALL let the engineer confirm, correct and reject a proposal, agree with a duplicate or count it, accept a proposal as an extra work, and change or reject confirmed volume. It SHALL ask before a rejection, because it is final.

#### Scenario: Question about a cable
- **WHEN** m08 asks which cable it was, and the engineer chooses line 2 with 45 m
- **THEN** line 2 has 45 m more

#### Scenario: Duplicate
- **WHEN** the panel from m12 is confirmed and the engineer agrees that m13 is its duplicate
- **THEN** m13 is closed, and line 9 still has 1

#### Scenario: Rejection by mistake
- **WHEN** the engineer presses "Відхилити" and does not confirm it
- **THEN** the proposal does not change

### Requirement: The estimate shows volumes and prices
The screen SHALL show for each line the planned, confirmed, taken and available quantity, the excess and the price, and SHALL let the engineer change the price. It SHALL show the totals that the server gives, with the rest of the estimate, and SHALL NOT calculate others.

#### Scenario: New price
- **WHEN** a draft has line 3 at 16.87 and the engineer changes the price to 17.00
- **THEN** the estimate shows 17.00, and the draft still shows 16.87

### Requirement: An act is composed on the screen
The screen SHALL offer all available volume of each line by default and let the engineer take a part of it or nothing. It SHALL mark lines above the estimate and SHALL NOT forbid to take them.

#### Scenario: Everything by default
- **WHEN** line 3 has 185 m available and the engineer changes nothing
- **THEN** the act takes 185 m of line 3

#### Scenario: Nothing from a line
- **WHEN** the engineer clears the quantity of line 2 and creates the act
- **THEN** the act has no line 2, and its volume stays available

#### Scenario: More became available
- **WHEN** the form is open, the engineer has not touched line 1, and 35 m more are confirmed for it
- **THEN** the form offers the new available quantity

### Requirement: Acts are led through their statuses
The screen SHALL show the acts with their period, status and totals, the lines of one act, and a button for each next status that the server names. It SHALL ask before a change of status.

#### Scenario: Agreed act
- **WHEN** an act is agreed with the customer
- **THEN** the screen shows no buttons for it

#### Scenario: Cancelled draft
- **WHEN** the engineer cancels the draft № 2 with 85 m of line 3
- **THEN** the act is shown as cancelled, and 85 m are available again

### Requirement: Extra works are shown with a note
The screen SHALL show the accepted extra works apart from the estimate, say that they are not in acts, and let the engineer change or delete the note.

#### Scenario: Note about the price
- **WHEN** the engineer writes a note to 3 motion sensors and then clears it
- **THEN** the note is saved, and then deleted

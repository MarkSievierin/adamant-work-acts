# Ask before a question adds volume to a counted line

## Why
In a live run the model returned m11 ("yesterday I wrote 40 m, in fact 35") as a question and not as a correction: the date in the text does not match m05. Such a question has no link to the earlier work. So the engineer could confirm 40 m and then 35 m, and the line got 75 m without a word from the system.

## What Changes
- When the engineer confirms a question, and its line already has confirmed volume, the server refuses and names the quantity and the messages that are counted.
- The same happens in the other order: the question is confirmed first, and then work from an earlier message.
- The engineer either changes the earlier quantity and rejects the question, or states that it is separate work. This is the consent that already exists for forwards.

## Capabilities

### Modified Capabilities
- `volume-confirmation`: a question does not add volume to a counted line silently.
- `engineer-screen`: the question about separate work has one more reason.

## Impact
- `VolumeLedger`, one new code of a refusal, one query. No migration, no new field in the API.

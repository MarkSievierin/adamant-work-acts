# Proposal

## Why
The engineer needs the messages of the chat in the system before anything can be proposed. The same export is loaded again and again, so a repeated import must not double the work.

## What Changes
- Any file in the format of `povidomlennya.json` can be imported. A file with an error is refused as a whole, with the position of the error.
- Known messages are skipped, changed ones are reported as conflicts.
- A forward is linked to its original without the model. A forward without an original becomes a question to the engineer.
- If volume is already counted for a forward and its original is imported later, the import warns about it.
- The same work cannot be counted silently from both a forward and its original: the engineer has to say that it is separate work.
- A processed message shows who processed it: the import, the model or the engineer.
- A console command imports a file until the API exists.
- The import returns the number of new messages, skipped messages, forwards and conflicts.

There is no model, no endpoint and no screen in this change.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `message-extraction`: invalid files, the result of an import, and forwards that cannot be matched.
- `volume-confirmation`: volume from a forward and from its original.

## Impact
New `Import/ChatExportParser` and `Application/Chat/ImportChat`, queries in `ChatMessageRepository`, and methods of `ChatMessage` that link a forward. `ConfirmProposal` and `ChangeConfirmedWork` get one more optional parameter. A migration adds the column `processed_by` to `chat_message`.

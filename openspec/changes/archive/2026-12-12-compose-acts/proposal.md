# Proposal

## Why
The company is paid by acts. They must take only available volume, keep their prices and never bill the same volume twice.

## What Changes
- The engineer composes an act for a period from the available volume of each line.
- The act is sent, agreed or cancelled, and its number is never reused.
- The engineer changes the price of an estimate line, and existing acts keep their prices.

There are no endpoints and no screen in this change. It starts after `confirm-volume` is merged.

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `completion-acts`: invalid acts and the change of a price.

## Impact
New use cases in `backend/src/Application/Act/`, calculation and transitions in `Act` and `ActStatus`.

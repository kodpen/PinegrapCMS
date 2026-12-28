---
name: assistant-chain-relay-own-values
description: Try again from here on a card of several steps writes only what the card was asked to change, in a field that holds a map or a list too; ws_change_relaid() (#22885)
---

## What does a stopped step write when it is tried again?
- Only what its card was asked to change. A field that holds a map or a list (answers, a row's cells, page words and texts, prices of markets, people, tags, options, pictures, tax and rate lines, bundle items, a plan's steps) takes every other entry as the record has it now, on both sides: the card does not list it and the press does not write it (PR #22886).
- Before, only the old values were read again and the whole new list stayed, so a phone corrected by hand went back to the old one beside the e-mail the card changed.

## Where is it?
- `ws_change_relaid($field, $item, $record)` in `includes/workspace/change_relaid.php`: the one place for every kind, used by `ws_change_chain_relay()` (lays the stopped step) and `ws_change_chain_already()` (is anything left to do?). A new field type that holds several values is added there, and to its test.
- The single card, the bulk card and a flow's box do not try a stale change again, so they do not call it.

## What if the same entry was corrected by hand?
- To what the card wanted: nothing is left, the step counts as done without a write and the chain goes on.
- To a third value: the card shows third to wanted and asks.
- A list of exactly one entry on all three sides is one value: the card's stands.

## How is an entry of a list known?
- `ws_change_relaid_key()`: options by attribute (by option too where the attribute holds several), bundle items by product, plan steps by id, tax lines by the name before the last colon, rate and cutoff lines by what is before the first colon, day lines by the day. Others are themselves.
- Order counts for pictures, a plan's steps and a field's choices: the card's order is kept if it moved entries, else the record's. What was added at the end stays at the end.

## What if the form lost the field meanwhile?
- The step stays stopped and says which text field the form does not have; page words that are gone say so too. Laid without them the step would be called done.

## A reply after a step that corrected the address?
- The reply was proposed to the old address: its press is refused once. The card then shows the corrected one and asks again, only if an applied update of the submission's answers in the same chain stands before it. A colleague's answer still stops it, and so does an address changed by hand.

## What is not read again?
- A step's markers of a state it was proposed in (an order, a booking, an invoice draft of another kind): such a step stays stopped.

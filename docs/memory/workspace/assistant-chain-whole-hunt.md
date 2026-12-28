---
name: assistant-chain-whole-hunt
description: A bug hunt of a chain of changes on one card (2026-12-28): what was looked at, the eight faults fixed, what was left and what reads sound
---

## What was looked at?
- A chain put together, drawn, corrected, applied step by step and told afterwards: `change_chain*.php`, `change_form_reply.php`, `change_erp_account.php`, `ai_chain*.php` and `pg_assistant_chain.js`. Money in a chain has its own hunt (`assistant-chain-money-hunt.md`).

## What was fixed (#22652)?
- A step whose record changed offered no switch, tick or text any more, so one that needs a tick could not be tried again from the card.
- A form reply held back because somebody else answered said "The record changed … try again", and trying again never helped.
- A quote made into an invoice whose request died at the end: the later step on the invoice took the quote's number for the invoice's.
- A step undone while the chain still waited was told in the channel as "changed".
- A chain that works on a record an earlier step deletes was taken, and stopped half way.
- A needed tick stayed set when its sentence changed ("3 pieces go back" to "5 pieces").
- The same card in two places: a tick set in one did not show in the other, and the press in the first was held back.
- A step stopped at a changed record still showed the assistant's sentence with the old figure ("for $500.00") beside the new total.

## Which rules hold since?
- A chain with a step on a record an earlier step deletes is refused as it is proposed (`ws_change_chain_input()`): the record would be in the Recycle Bin.
- A stale step shows the record's values as they are now, only for what it changes (`assistant-chain-relay-own-values.md`), and offers its choices again; the assistant's sentence about it is not shown from then on, also after "Try again from here" (`moved` in `snapshot.chain`, `ws_change_chain_card()`). A form reply held back keeps its own reason, unless this chain corrected the address.
- A step that makes a record of another kind (a quote its invoice) and died before that was kept is answered by the quote's own `invoice_id`, never by the quote's number (`ws_change_chain_made()`).

## What was left?
- A right taken away after the proposal: when the chain stands at that step the card has no "Apply" for the others either; the person dismisses it and asks again. The proposal itself is refused without the right, so it is rare.
- A step left out writes no line in the activity log, while "Leave the rest" does.

## What reads sound?
- Two presses at once, a press repeated after a lost answer, the order of leaving steps out, an undo beside a running chain, a contact made by one step and tied to a form by the next, an ERP account of a contact that has one.

Related: assistant-chain-apply.md, assistant-chain-card.md

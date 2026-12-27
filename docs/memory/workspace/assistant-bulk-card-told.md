---
name: assistant-bulk-card-told
description: What Pinegrap AI is told of a card of many rows (orders, tasks, plan items): records and rows counted apart, the records of each step by name, refused rows; the later turn and read_card
---

## What was wrong?
- Asked for the paid orders of the day, the assistant proposed the right card and wrote other order numbers beside it, those its search had read, and called the rows orders: five rows of three orders became "5 orders" (issue #22147). It was told only the number of rows.

## What is it told now?
- `ws_bulk_work_told()` (`includes/workspace/bulk_work_told.php`, loaded where used) reads the rows the card really keeps, never the filter: `card` (the card's own heading), `records` ("3 orders") and `rows` (5) apart, `steps` (each step, its rows and its records by name), `left_out` (records with one reason together, with the step in the reason).
- An order is named by its number alone (`#1731`), a task by number and title, a plan item by its title; never by an internal id. The customer's name stays on the card.
- `numbers` says once that these are order numbers and not ids, so that none is written inside a tag (`assistant-numbers-read-and-named.md`).
- One list names at most 20 records (`WS_BULK_WORK_NAMES`) and 400 characters, then "and N more"; the counts are always whole.
- A refused task is named by its number alone.

## What is a later turn told?
- `ws_talk_card()` tells the same facts in place of the card's stored JSON, of which 160 characters fitted: the heading, a line for each step, and lines apart for rows already applied, left out or not proposed. "Is #1748 on the card?" is answered from there.
- `read_card` gives the same lines with every name, before the stored rows.
- Rows a reader may no longer see give no facts at all (`ws_change_values_read()`).

## What of an answer others read?
- The rule of `assistant-contact-values.md` and no new one: the heading without its values, and contact values in a title masked.

## What are Claude and the applications told?
- The answer to their rehearsal and to their proposal carries the same facts as `many` in the card's row (`ws_change_card_many_told()`), taken off when the asker may not see the card's values.

## And cards of products and other records?
- `ws_change_bulk_told()` gives the first three names as `first`, and `more` for how many it does not name.

## Where is it tested?
- `tests/workspace_bulk_work_told_test.php`.

Related: docs/memory/workspace/assistant-chain-many-orders.md, docs/memory/workspace/assistant-bulk-work.md, docs/memory/workspace/assistant-talk-told.md

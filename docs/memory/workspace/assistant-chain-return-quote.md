---
name: assistant-chain-return-quote
description: The chains of a return request and of a sales quote: a return's moves as steps of one chain, the invoice a quote's step hands on, can_now of both, where a new step is added
---

## How does a chain carry a return through its moves?
- A return's moves all set `status`, so its kind declares `follows` (`ws_ai_store_kinds()`): a step on a record of such a kind is laid on the record as the earlier steps of the chain leave it, not as it is now (`ws_change_chain_followed()`, `includes/workspace/change_chain_records.php`).
- Opening a return and its label are in `assistant-chain-return-open-label.md`.
- Approve, received, refunded are three steps of one card. A step the state before it does not allow is refused at the proposal, with the return screen's own words.
- Each such step needs the one before it (`after`): a step left out alone is refused while a later one stands on it.
- One refund an order in a chain: returns of one order may be steps of one chain, a second refund of that order is refused at the proposal. A refund never counts as already done.
- "Refund without the goods" and "not sent" that somebody made by hand meanwhile count as done (`ws_change_chain_already()`).
- The result names each move and no amount (`ws_change_chain_moved_to()`).

## Can a return's step be undone, and what does the press say about the e-mail?
- No: every step carries "Cannot be undone"; a move that writes to the customer carries "E-mails the customer".
- A mail that did not go is told at the press, as the return's screen tells it (`ws_ai_store_return_unmailed()`); the move itself stands.

## How is a quote made and turned into an invoice in one chain?
- Step 1 creates the quote, step 2 is `invoice` with id `step:1`; it makes an invoice draft and gives it no number.
- The kind says what an action makes with `makes` (`invoice` => the answer's `invoice_id`). A later step that names the invoice step gets the invoice, not the quote (`ws_change_chain_hands_on()`), as soon as a kind with the tag `invoice` exists.

## What does can_now say of a return and of a quote?
- `read_record` of a return: the states it may become and whether a refund is possible with why not (`ws_change_return_now()`). A cancelled order's return offers neither a refund nor "without the goods".
- Of a quote: its state and, for the invoice and each move, whether it is possible (`ws_change_quote_now()`); it needs `erp:read`, and a read-only ERP user is told why not.

## Where does a new step go?
- A new move of a quote: `ws_quote_moves()` and `ws_quote_left()` (`assistant-chain-quote-moves.md`).
- A new move of a return: its line in `ws_change_chain_left_return()`, which says what row the move leaves; without it the next step is checked against the wrong state.
- An action that makes another record (a return's invoice, a label): `makes` on its kind.
- An action with no field of its own: the list of such actions in `ws_change_chain_later()`.
- The kinds stay in `ai_store_kinds.php` (return) and `changes.php` (quote); nothing of a chain is written there but these keys.
- Tests: `tests/workspace_change_chain_records_test.php`.

Related: docs/memory/workspace/assistant-chain-apply.md, docs/memory/workspace/assistant-chain-order-documents.md

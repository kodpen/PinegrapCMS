---
name: assistant-order-number-in-tag
description: An order's number an assistant wrote inside its tag (<#order:1746> opens the id 1746): when the answer is put right, beside a card or after a side read (#22412, #22571), and what stays
---

## What is put right in an answer that still has such a tag?
- `ws_answer_order_numbers_said()` (`includes/workspace/order_number_tags.php`), before the answer is stored: a tag of an order the asker cannot open or that does not exist, whose number is the number of exactly one order of the card made with this answer, gets that order's id.
- The orders a side read of the same request looked at are taken in the same way (`ws_answer_aside_numbers_said()`, from `orders` in `$state['asides_done']`), before the answer is handed over (#22412).
- A tag that opens an order stays, as it may be the right one, but for the case below. Beside a card of rows alone it always stays.

## When is a tag that opens another order put right?
- After a side read, where all of this holds (`ws_answer_order_tags_misread()`, #22571): the request read no order with the tag's id (`seen`, or an `order_id` in the conversation), the id is no order the side read looked at, the order it opens has another number, and exactly one order looked at has that number and is open to the asker.
- And the number is written beside that very tag: `(1746)`, `#1746`, `order 1746`, `no. 1746`, `1746 numaralı`, before it or behind it, or alone in the next cell of a table. A bare `1746`, an amount or a tag alone changes nothing.
- `seen` keeps 500 records: a request that filled it is left as it is, since an earlier read may have fallen out.
- A cart without a number is labelled with its id ("Incomplete #1746"): that is not an order's number.
- Invoices, quotes, waybills and receipts need no such rule: their numbers carry a series and never read as an id. Returns and purchase orders have no tag.
- A later answer without a card or a side read of its own is left as it is.

## Where is it done, and tested?
- `ws_ai_final()` and `ws_ai_finish_answer()` call `ws_answer_aside_numbers_said()` with the request's state, before the answer goes to a channel, a talk, a note, a task or a job; `ws_ai_deliver()` then reads it beside its card.
- `tests/workspace_order_number_tags_test.php`.

Related: docs/memory/workspace/assistant-numbers-read-and-named.md, docs/memory/workspace/assistant-side-read-notes.md

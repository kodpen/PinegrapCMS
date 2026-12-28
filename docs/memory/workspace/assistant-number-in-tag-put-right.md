---
name: assistant-number-in-tag-put-right
description: An order's number Pinegrap AI wrote inside a tag (<#order:1790>, read as "Deleted record" or another customer's order): how the server tells it from an id and puts it right (#22241, #23026)
---

## What is put right in an answer that still has such a tag?
- `ws_answer_order_numbers_said()` (`includes/workspace/order_number_tags.php`), before the answer is stored: a tag of an order the asker cannot open or that does not exist, whose number is the number of exactly one order of the card made with this answer, gets that order's id.
- The orders a side read of the same request looked at are taken in the same way (`ws_answer_aside_numbers_said()`, from `orders` in `$state['asides_done']`), before the answer is handed over (#22412).
- A tag that opens an order stays, as it may be the right one, but for one certain case after a side read: its own number stands right behind it, `<#order:1746> (1746)`, that number is one looked-at order's, and 1746 was given to the assistant neither as a tag (`seen`) nor as an `order_id` in its messages (`ws_answer_number_twice_said()`, #22571).
- There `(no. 1746)` and `(1746, $520.00)` count too; before the tag, without brackets or in a table cell of its own it stays. With 500 records in `seen` nothing is certain and it stays. The rest is kept out by the sentence and the side read's tags alone.
- Any other answer, a later one too: `ws_answer_told_numbers_said()` (#23026), last before it is handed over. A tag is taken for a number when the assistant was told `#1790`, `order 1790` (in any panel language) or that `order_number` and never that id: no such tag, no `id` 1790 in what it was told. Then it gets the id of the one order of that number the asker may open, else the plain number `#1790` stands there.
- Nothing is changed with 500 records in `seen` or in a conversation made shorter: an id told earlier may be missing.

## Why not a sentence in the prompt alone?
- The sentence is there (`numbers` of a card of rows, `note` of `card_warns`), and the tag stands beside the number where the asker may open the order. A model still writes a number into a tag now and then (1 of 3 askings in #23026, before the tag was told), so the server looks too.

## Does it point a person at an order they may not open?
- No: an order the asker may not open and a number no order has read the same, the plain number, so nothing is learned from it. Each reader of the message then sees a tag by their own rights, as any tag.

Tests: `tests/workspace_order_number_tags_test.php`, `tests/workspace_change_card_warning_test.php`.

Related: docs/memory/workspace/assistant-numbers-read-and-named.md, docs/memory/workspace/workspace-change-card-warning-told.md

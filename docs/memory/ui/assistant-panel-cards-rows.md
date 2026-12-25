---
name: assistant-panel-cards-rows
description: "Compare" on a proposal's card that holds a list (variant set, bulk change, a new record's lines): the window "All rows", its 50 row limit, where the rows are kept and who gets them
module: assistant_panel
---

## Which cards list their rows?
- `ws_talk_change_table()` (`includes/workspace/assistant_talk_cards.php`, pure) gives the card's `table` (head, rows, more, note):
- a variant set: its attributes, SKU and price; a price typed for one variant ends in "*" with a line under the table;
- a bulk change: Record, Before, After (new records: Record, Value; a deletion: Record); many new variant sets: every variant with its set (`workspace/workspace-bulk-variant-sets.md`, at most 400);
- a new record with more fields or lines than its card shows (6), a sales quote's lines for one: Field, Value.
- Not a card of pictures for many products (its rows are on the card, folded) nor an MCP call.

## Which cells stay on one line?
- The columns `table.keep` names, a set's SKU and price: a wide table scrolls in its own box, a code is never cut in two.

## How many rows?
- At most `WS_TALK_COMPARE_ROWS` (50), then "30 more", counted from the records the change reaches.
- A bulk change's rows are read once, when it is proposed (`ws_bulk_sample()`, `WS_BULK_ROWS` 50, in the proposal's `snapshot`): read later they would show the value after as the one before. A proposal made earlier holds its first five.

## Who sees them?
- The person who asked, in their talk. A channel's card keeps the first five rows (`WS_BULK_SAMPLE`); the rest is not sent to its readers.

## Test?
- `tests/workspace_answer_shows_test.php`. PR #18954.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/ui/assistant-panel-cards-bulk-mcp.md

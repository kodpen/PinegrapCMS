---
name: assistant-panel-cards-rows
description: "Compare" on a proposal's card that holds a list (variant set, bulk change, a new record's lines): the window "All rows", which rows the card carries and which it asks for
module: assistant_panel
---

## Which cards list their rows?
- `ws_talk_change_table()` (`includes/workspace/assistant_talk_cards.php`, pure) gives the card's `table` (head, rows, more, note):
- a variant set: its attributes, SKU and price; a price typed for one variant ends in "*" with a line under the table;
- a new record with more fields or lines than its card shows (6), a sales quote's lines for one: Field, Value.
- A change of many records of any kind has no `table` but `list`: the window asks for every record (`workspace/bulk-card-every-record.md`). An MCP call has neither.

## Which cells stay on one line?
- The columns `table.keep` names, a set's SKU and price: a wide table scrolls in its own box, a code is never cut in two.

## How many rows?
- All of them: a set's variants and a new record's lines come with the card, a bulk change's records a part at a time.

## Who sees them?
- Whoever sees the card's values; a bulk change's records: `workspace/bulk-card-every-record.md`.

## Test?
- `tests/workspace_answer_shows_test.php`. `tests/workspace_bulk_compare_test.php`. PR #18954, #24279.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/ui/assistant-panel-cards-bulk-mcp.md, docs/memory/workspace/bulk-card-every-record.md

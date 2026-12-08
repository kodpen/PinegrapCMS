---
name: bug-hunt-areas-page-bridge
description: Bug hunt of a live page's data bridge, the site's end (page_bridge.php, the shell's part, the card's calls), 2026-12-08: three faults fixed, what read clean, what was left and why
module: guarded_frame
---

## What was the area?
- Given by a coordinator on 2026-12-08: the calls a published canvas page makes (`who`, `tables`, `rows`, `add`, `change`), their rights, bounds and answers. Start files `workspace/canvas-bridge.md`, `canvas-tables.md`, `canvas-consents.md`, `canvas-measures.md`.
- Read: `includes/workspace/page_bridge.php`, `canvas_consents.php`, the shell's part `pg_guarded_frame_bridge_script()`, `assets/js/workspace_page_card.js` (bridge, first-write dialog), `ws_page_call` and `ws_page_consent` in `actions.php`, and the table functions they call.

## What did it fix? (tests/workspace_page_bridge_test.php)
- A write binding showed as "write" to a reader who only views the table: `tables` and `rows` answered `access: write`, so a page drew edit buttons that each answered `forbidden`, and the first-write question listed that table as "Writes". `ws_canvas_reader_access()` now gives `write` only when the binding writes and the reader may write the table (owner decision #8850: the rights of the person looking); the question asks only about tables the reader can write.
- A page's `join`, `dir` given as a list put "Array to string conversion" warnings in the site's error log on every read, and `sort: true` sorted by column 1. `ws_page_bridge_rows_args()` takes the words only as strings and the sort only as a number or digits.
- A row deleted between the bridge's read and the table's update answered `forbidden` "You cannot change that table."; it answers `invalid` "That row could not be found: it may have been deleted." as a row already gone does.

## What read clean?
- The canvas is always the card's (`message_id` of the frame), never the page's; the shell takes requests only from its document frame and answers only from the parent; the bounds (ids, call names, 16 KB, 8 waiting, 120 a minute, 1 MB) match the site's check.
- `ws_page_bridge_answer()`: deleted message, no page part, guest, a channel the reader does not read all answer `not_found`. `rows` checks the binding before the reader's view right; `add`/`change` check binding, write binding, write right, consent, then the row belongs to the table (`ws_wtable_row(table, row)`).
- Conditions on lookup columns run before the lookups are filled, so a page cannot filter by values of a table it does not read; lookups and rollups are filled with the reader's rights.
- The consent state per page version, the answer refused for an old version, "Don't allow" and Escape both storing no.

## What was left, and why?
- `tables` gives each column's id, name and type but not its options (status keys, list choices), so a page cannot offer a status choice from the table: a widening of what a page reads, not a fault fixed here.
- The consent dialog stays open when the channel is left; its answer is kept, the waiting request is dropped with its frame. Harmless.

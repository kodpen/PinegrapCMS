---
name: bug-hunt-areas-workspace-one-table
description: Bug hunt of the Workspace one table (2026-12-05, PR #13583): the channel table card's store and read (OT1), Data table store, rows, bin, starters; three fixes, what read clean, what is left
---

## Which area was it?
- Plan `workspace-one-table`, step OT1 (the card's store and read): `includes/workspace/wtable_card.php`, `wtables.php`, `wtable_rows.php`, `wtable_bin.php`, `wtable_starters.php`, and `table_card` in the API's message (`api_resources.php`). PR #13583.

## What was fixed?
- "Show in the channel" of a table moved to another channel answered "This table has its card in the channel already.": the old channel's card counted. A card counts only in the table's home channel now (`ws_wtable_card_in_home()`).
- Editing a card message's words (panel action `ws_edit`, `PATCH /workspace/messages/{id}`) rewrote its `ws_refs` lines, so the card vanished for good while the column still named it and "Show in the channel" refused. Cards are found by the column first (`ws_wtable_card_links()`).
- A row added, deleted or restored from the bin did not redraw the card in an open conversation (old rows and count until reload): those three writes now call `ws_wtable_card_touch()`.

## What was read and found clean?
- The two actions' refusals and the rollback of a table whose card could not be posted, the starters' name fallback, the card's access per reader (binned head, gone), the grouped reads, the bin's put, restore and purge hooks, the API's `table_card` shape.

## What is left?
- After a table moves to another channel, its old card in the first channel keeps showing the live table to readers who still reach it (a share) until a new card is posted in the new home: whether the move should clear `card_message_id` is a behaviour question, not changed.
- `changed_by` is the newest row write while `changed_at` is the table's `updated_at`: after a row delete or a rename the two can name different changes; as the step defined them, not changed.

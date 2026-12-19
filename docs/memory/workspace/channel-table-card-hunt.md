---
name: channel-table-card-hunt
description: Bug hunt of a channel Data table's card (wtable_card.php, workspace_table_card.js): the four faults fixed, what read clean, what was left open
---

## What was fixed?
- Two people pressing "Show in the channel" at once both passed `ws_wtable_card_post_check()` before either card was written: the table got two cards. `ws_wtable_card_post()` now runs the check and the write under a `GET_LOCK` of the table (named with the database, as the translation jobs do) and reads the table again inside it; the second press gets `card_exists`.
- An edit of a card message's words (`ws_message_edit()`, the panel or the API) wrote its `ws_refs` lines again from the new words only and lost the `wtable_card` line: once the table was deleted for good the message showed its words, not "This table was deleted.". The edit now keeps the line (`ws_wtable_card_edit_tokens()`, pure `ws_wtable_card_ref_tokens()`).
- A table moved to another channel, or out to its owner's own tables (`ws_wtable_home_set()`), did not touch its card: an open conversation of the channel it left kept its rows on the screen of members it no longer reached, until the next change. The move now calls `ws_wtable_card_touch()`.
- A formula cell that failed showed empty on the card; the grid writes `#CODE`. `ws_wtable_card_build()` now writes the error as the grid does.
- Tests: `tests/workspace_table_card_test.php`. The lock was tried only by reading the code: two presses at the same moment need a sandbox with two browsers.

## What read clean?
- Reach: a stranger, a guest (`ws_wtable_access()` needs `member`), a member who left a private channel, a person's own table (`not_channel_table`), a direct or group message (`channel_unwritable`) get what `channel-table-card.md` says.
- Binned: head only, `can_restore` from the same `manage` test as `ws_wtable_restore_check()`; gone: state and table id only.
- A card left in the channel a table moved from: not counted by `card_exists`, shown only to readers the table still reaches; an older card of a table with a newer one gives nothing.
- A failed message takes the new table back (`ws_wtable_delete_final()`); refusal sentences come translated from `ws_message_send_check()` or `ws_wtable_card_refusal_text()`, with their field.
- `ws_wtable_card_touch()` is called on row add, change, move, delete and restore, a column made, changed, moved, retyped or deleted, a rename, the bin, a restore and the final delete.
- The drawing: every word through `kit.el()`'s `textContent` or `setAttribute`; texts from `ws_wtable_card_js_strings()`; the links only for a live table the reader reaches.

## What was left open?
- A row written from a site page touches the card only when its table's rules open `notifications` (`data-site-writes.md`): with the rules' default the card shows old rows until another change. Recorded behaviour, not changed here.
- `changed_by` is the newest row write while `changed_at` is the table's `updated_at`: after a rename by another person the foot names the last row writer with the rename's time. As `channel-table-card.md` records it.
- A lookup or rollup column on the card is drawn left-aligned and a lookup of a status as plain text; the grid also draws a lookup of a status as plain text.
- `ws_wtable_cards_map()` reads the first rows and the joined texts per live table (one set of queries per card shown), as recorded.
- A flow run card (`flow_run_cards.php`) loses its `ws_refs` line on an edit of its message's words the same way; outside this area.

Related: docs/memory/workspace/channel-table-card.md, docs/memory/workspace/channel-table-card-look.md

---
name: channel-table-card
description: A channel Data table's card in the conversation (OT1): ws_wtables.card_message_id, actions ws_wtable_channel_new and ws_wtable_card_post, table_card live/binned/gone
---

## What ties a table to its card?
- `ws_wtables.card_message_id` (2026.11.0, step 11.0.314): the message that carries the card, 0 for none; a table has one card, the newest. Drawing `channel-table-card-drawing.md`, `workflow/decisions-made-workspace-56.md`.
- The message also holds a `ws_refs` line (`ref_type` `wtable_card`, `ref_id` the table), as a flow run card does: a table deleted for good leaves no row, the line lets the card say "gone".
- Code: `includes/workspace/wtable_card.php`; drawn by `workspace_table_card.js` (`channel-table-card-look.md`); tests `tests/workspace_table_card_test.php`. Before the step (`ws_wtable_card_ready()` false) no card is made or read.

## How is a channel's table made with its card?
- Panel action `ws_wtable_channel_new` (`channel_id`, `name`, `starter`, `samples`): `ws_wtable_channel_new_check()` refuses a direct message or a group one (`channel_unwritable`), an unknown starter (`starter_unknown`), then the store's `ws_wtable_create_check()` with `channel_id` (name, 500 tables a channel), then `ws_message_send_check()`.
- The table is made by `ws_wtable_create()` or `ws_wtable_starter_create(…, $channel_id)`; the card's message is posted as the person ("Added a table: <name>"); a message that fails takes the table back (`ws_wtable_delete_final()`).
- Refusals: `ws_wtable_card_refusal_text()` (the channel sentences of `ws_wtable_home_refusal_text()`, else the screen's words); the action answers `field` for the window.

## How does a table made in Data get a card?
- The table screen's "⋯" › "Show in the channel" (`wt_action=card_post`, `workspace_wtables.php`), offered while `ws_wtable_card_post_check()` allows it; a notice, the screen stays.
- Panel action `ws_wtable_card_post` (`table_id`) does the same: a live channel table, by whoever may write in it (edit, so may post in the channel), with no card in a live message of its home channel (`card_exists` 409; `not_channel_table` for a person's own table). A card left in the channel a table moved from does not count (pure `ws_wtable_card_in_home()`). It posts one and moves the column.
- Both actions are `item` in `ws_direct_action_classes()`.

## What does a reader get?
- `ws_wtable_cards_map($viewer, $message_ids)`: the cards found by the column first, then the `ws_refs` lines (pure `ws_wtable_card_links()`): an edit of the words (`ws_edit`, the API) rewrites the refs and kept no card before; one read of the tables (binned too), one of the columns, one of who wrote the newest row; the first three rows per live table. Built for the viewer with `ws_wtable_access()`; pure `ws_wtable_card_build()`.
- A card: `table_id`, `state` (live, binned, gone), `name`, `url`, `columns` (first four: id, name, type), `more_columns`, `rows` (three, each cell `text` as the grid writes it and `color` of a status chip), `row_count`, `changed_by` (newest row write), `changed_at` (the table's `updated_at`), `can_write`, `can_restore` (a binned table, for its manager).
- A stranger the table does not reach gets no card: the message's words show. Binned: head only. Gone: state and table id only, for whoever reads the message. An older card of a table with a newer one gives nothing.
- Payload: `table_card` in `ws_message_payload()` (`$extra['table_cards']`); the panel offers no Edit for such a message. API: `table_card` (`WorkspaceMessageTableCard`, `ws_api_message_table_card()`; `can_restore` is not shown there).

## What keeps the card in step?
- `ws_wtable_card_touch()` touches the card's message on a row added, changed, moved, deleted or restored from the bin, a column change, a rename, the bin, a restore and the final delete: the next sync draws it again, no message is written.
- A deleted message (`ws_message_delete()`) drops its refs and clears the column (`ws_wtable_card_message_deleted()`); the table stays in Data.

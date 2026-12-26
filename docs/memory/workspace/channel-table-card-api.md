---
name: channel-table-card-api
description: The external API and MCP of a channel table's card and column order: starter, samples and card on POST workspace/tables, POST workspace/tables/{id}/card, card_message_id, position on a column's update
---

## How does an application make a table as the "Table" window does?
- `workspace.tables.create` (POST /workspace/tables) takes `starter` (a key of `ws_wtable_starters()`: contacts, checklist), `samples` (the starter's sample rows) and `card` (post the table's card in `channel_id`). With a starter, an empty `name` or `description` takes the starter's; `name` is no longer required by the route, the store refuses an empty one (`name_empty`).
- With `card` the handler runs `ws_wtable_channel_new_check()` before the dry run and `ws_wtable_channel_new()` after it, the panel's own pair (`channel-table-card.md`); `ws_wtable_channel_new()` now also takes `description` (the window sends none). Without `card`: `ws_wtable_create_check()`, then `ws_wtable_starter_create()` or `ws_wtable_create()`.
- A channel that refuses the message answers 422 validation_failed with `message_refused`, field `card` (`ws_api_wtable_card_refused()`). The answer carries the columns the starter made.

## How does an application post a card for a table that has none?
- `workspace.tables.card` (POST /workspace/tables/{id}/card, 201, dry run): the table's "Show in the channel", through `ws_wtable_card_post_check()` / `ws_wtable_card_post()`. Refusals as the panel's: `not_channel_table` 422, `card_exists` 409, `message_refused` 422, binned or unreached 404. An MCP tool, as posting a message is; Claude only in a channel where it may be asked.

## Where does a client see the card?
- `card_message_id` on `WorkspaceTable` (`ws_api_wtable_present()`): the card's message while it still stands in the table's channel (`ws_wtable_card_live()`), else 0, in one table's read and in the list alike. The list reads the cards' messages in one query (`ws_wtables_cards_live()`); before #21046 it gave 0 for every table.

## How is a column moved?
- `position` (1-based) on `workspace.table_columns.update`: `ws_wtable_column_move_check()` before the dry run, `ws_wtable_column_move()` after the rename or options; the dry run's `fields` lists `position`. The Data screen's "Move left" and "Move right" use the same pair.

Related: docs/memory/workspace/channel-table-card.md, docs/memory/workspace/agent-channel-flag.md

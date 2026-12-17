---
name: workflow-table-row-stores
description: A Data table row's add, change and delete split into the team access test, the cell checks and the store write, each store taking the events to start
---

## How is a row check split from its team access test?
- Each team check keeps its access test and calls the rest: `ws_wtable_row_create_check()` -> `ws_wtable_row_create_cells_check()`, `ws_wtable_row_update_check()` -> `ws_wtable_row_update_cells_check()`, `ws_wtable_row_delete_check()` -> `ws_wtable_row_delete_revision_check()`.
- The writes: `ws_wtable_row_create_write()` -> `ws_wtable_row_create_store()`, `ws_wtable_row_update_write()` -> `ws_wtable_row_update_store()`, `ws_wtable_row_delete()` -> `ws_wtable_row_delete_store()`, each with `$events`. A caller with access of its own (a site page, `pg_data_rows_write()`) calls the parts and takes the same key lock; no cell check is copied.

## Which events does a store start?
- `$events` null (every team write): all, as before. An array names those on (`ws_wtable_row_events_on()`): `flows` and `webhooks` in `ws_wtable_row_announce()`, `notifications` for the channel card (`ws_wtable_card_touch()`, `ws_wtable_touch($id, false)` skips it) and the tags' agent line.
- Source tests read the store functions for the announce, the card, the ws_refs tags, the number and the bin (`tests/workspace_*_test.php`).

Related: docs/memory/workspace/data-site-writes.md, docs/memory/workspace/workflow-table-key-column.md

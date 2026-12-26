---
name: assistant-record-last-changed
description: read_record tells Pinegrap AI and the model assistants when a record was last changed and by whom (last_changed): where the time comes from, who is told the person, what a kind without a time says
---

## How does an assistant know when a record was last changed?
- `read_record` answers `last_changed` for every kind it knows: `{"when": "25.12.2026 01:22", "zone": "Europe/Istanbul", "by": "admin", "told_only": true}`. The time is in the site's zone (named in `zone`), date order and clock (`pg_short_time_text()`), `by` is the username the list screens show.
- It stands outside `fields`, and `told_only` says that no change takes it.
- Before #21753 only the fields a change may set were handed on, so the assistant said that a product has no change date although the Products list shows it.

## Where does the time come from?
- From the table's own columns, found by name in `ws_ai_changed_columns()` (`includes/workspace/ai_record_changed.php`): `last_modified_timestamp` and `last_modified_user_id`; `timestamp` with `user`; `<prefix>_timestamp` with `<prefix>_user` (page, folder, user, cregion, style); `updated_at` and `updated_by`. `pg_schema_has()` answers from its cache.
- `ws_ai_changed_sql()` adds them, and the username as a subselect, to the query that reads the record anyway: no query more. A row carries them as `__changed_at` and `__changed_by`; `ws_ai_changed_line()` turns them into `last_changed`.
- A creation time is never told as a change. `user_online_timestamp`, `token_timestamp` and a channel's `summary_updated_at` are not changes of the record.

## What does a kind without a time say?
- `{"when": null, "note": "The site does not keep when this was changed.", "told_only": true}`: a plan, a receipt, a channel, a glossary term. `ws_ai_changed_line()` writes it for any answer that brings no time, so a new kind says it by itself.
- A row whose own time is empty (0) says `No time of a change is kept for this record.`
- A new kind whose table has one of the columns above adds `ws_ai_changed_sql()` to its query, else it says that nothing is kept.

## When is the person left out?
- Where the table has no column for it (orders, tasks, returns, subscriptions, bookings, invoices): `"by": "The record does not keep who changed it."`
- Where the record's own screen does not show it to the asker: a file read only because its folder is public (`ws_viewer_folder_open()`), a comment (its screen names who added it), a note behind its notes lock. Then there is no `by`.
- `search_records` does not give `last_changed`: only one record read does.

## Tests?
- `tests/workspace_ai_record_changed_test.php`.

Related: docs/memory/workspace/workspace-ai-reading-tools.md, docs/memory/workspace/assistant-money-told.md, docs/memory/workspace/assistant-answer-inner.md

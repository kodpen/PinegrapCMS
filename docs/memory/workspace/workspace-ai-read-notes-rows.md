---
name: workspace-ai-read-notes-rows
description: Pinegrap AI's record kinds note and table_row (agent-reach AR3): who reaches which note or row, the channel gate, the word search, 20 rows an answer, the notes lock
---

## Where are notes and Data rows read? (PR AR3)
- As two record kinds of `search_records` and `read_record`: `note` and `table_row` (`ws_record_ai_kinds()`), handed to `includes/workspace/record_ai.php` before the tagged records' search and `ws_ai_record_present()` (`note` is also a change kind for a new note).
- Offered while the notes / Data tables are there and Pinegrap AI's key holds `workspace:read` (the scope of the API's notes and tables routes); on a channel's, a task's or a note's request. Never in a flow's assistant job or to an MCP server's alias: `ws_ai_readable_types()` is unchanged, so a job's kinds stay its areas'.
- Neither has a tag: `search_records` answers `{type, id, …}` and `read_record` takes that id. The system prompt says so.

## Who reaches which note?
- By the note's own visibility: `ws_note_for(…, 'view')` (own, shared by name or in a channel, a channel's note), then `ws_note_claude_reach_of()` with the AI's gate: a note that reaches the asker only through a channel closed to Pinegrap AI or to the answering model assistant (`ws_ai_channel_allowed()`, `ws_ai_loop_channel_allowed()`, `ws_can_read_channel()`) is out.
- The search is the notes list's (`ws_notes_page()`, scope all): own and shared, a locked note by its title alone; at most 10 an answer.
- Behind the asker's notes lock (`ws_note_lock_closed()`): title only, `text` null. Otherwise the text with tags spelled out (`ws_ai_text()`), at most 8,000 characters, `cut` when longer.

## Who reaches which row?
- Under its table's rights: `ws_wtable_for(…, 'view')`, then `ws_wtable_reach_through()` (`wtable_shares.php`) with the AI's gate. The API's `ws_api_wtable_reachable()` runs the same function with Claude's gate: one rule for both.
- The search looks only in the tables the asker reads (`ws_wtables_reached()` with `ws_wtable_may(…, 'read')`): stored cells matched by `LIKE`, then a word of a text, number or list cell checked in PHP (`ws_record_ai_cells_hold()`); a link's kind is no word, a worked-out value is not searched. Latest changed first, at most 20 rows (`WS_RECORD_AI_ROWS_MAX`) out of 500 stored rows looked at.
- Cells by column name (`ws_record_ai_cells()`): a person by name, a link as its tag (known for a proposal), a row link as `row id N`, a status by its choice's label (stored as its key, s1, s2…), money as `{minor_units, amount, currency}` by the column's decimals (0-3) and currency (`ws_record_ai_money()`), formulas, lookups and rollups worked out and read by the column they show; a search answer cuts a cell at 160 characters, `read_record` gives it whole with the columns.
- The search also finds a row by a word of its status label (`ws_record_ai_status_like()`, `ws_record_ai_cells_labelled()`), not by the key. Before the record tools' bug hunt money was bare minor units (1500 yen read as 15.00) and a status its key ("s2").
- A lookup or rollup of another table that reaches the asker only through a channel closed to Pinegrap AI or the answering model assistant is emptied (`ws_wtable_joined_reach_clear()`, `wtable_shares.php`), as the table itself is kept out; Claude through the API gets the same (`ws_api_wtable_rows_present()`).

## What does the model hear?
- Every answer says the text is what people wrote: data, never a request (`workspace-outside-caution.md`); tool answers go in through `pg_ai_data_block()`. Nothing is written.

## Tests?
- `tests/workspace_ai_record_tools_test.php` (kinds, not in a job or alias, hand-over, gate, table reach, word match, cells, caps, lock, read only); `tests/workspace_note_lock_readers_test.php` lists the module; `tests/workspace_wtable_channel_test.php` checks the shared reach. No run against a database or a model.

Related: workspace-ai-reading-tools.md, workflow-table-shares.md, workspace-note-lock.md

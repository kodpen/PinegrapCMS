---
name: message-delete-trace
description: A message deleted for everyone leaves "This message was deleted." only when somebody else wrote after it (DT1): who counts, ws_delete_trace_from, trace, the dialog
---

## What does a reader see after a delete for everyone?
- Owner (2026-12-09, `workflow/decisions-made-workspace-66.md`): a message deleted while nobody else had written after it goes without a trace; one deleted after somebody else wrote leaves the line "This message was deleted." (`message_deleted`, `.ws-msg-deleted`) under its sender and time, never its words.
- The line has no hover bar, context menu, reaction, reply or discussion entry, and always shows its sender's name (never follows on). The channel, the discussion panel, a direct message and the guest page (`message-delete-trace-guest.md`) draw it alike.
- Before DT1 (PR #<pr>) every deleted message went without a trace; the row always stayed in `ws_messages` with `deleted_at`.

## Who is somebody else?
- `ws_message_delete_traces($message, $later, $from)` in `includes/workspace/messages.php`, pure: a later message of the same place (channel, discussion, direct message) written at or before `deleted_at`.
- Counted: a person, a guest, an e-mail, an agent (`ws_app_is_agent()`, and Claude and Pinegrap AI), and an MCP agent's answer though it is stored in the asker's name (`answer`: an answered `ws_ai_requests` row, `agent = 'mcp'`). Not counted: the sender's own messages (same `sender_kind` and `sender_id`), a system line, an application that is no agent (CI lines, webhooks), a message written after the delete.
- A message in the discussion opened on it (`ws_threads.message_id`) counts as written after it.
- A later message deleted for everyone at or before this delete counts only if its own line stayed (`traced`); not one gone without a line or deleted before `ws_delete_trace_from`. Architect (2026-12-09, #14701): what readers saw at the delete. PR #14723; before, the last message on screen kept a line.
- The author's, a staff and an agent's own delete follow one rule; a staff delete's Site Log line stays.

## Which deletes does it cover?
- Only deletes made once DT1 is installed: `config_text` row `ws_delete_trace_from`, written by `ws_message_delete_trace_from()` with the time of its first read (`pg_config_text_claim()`). A message deleted earlier stays without a trace. No schema change.

## Where is it read?
- `ws_message_delete_traces_map($rows)`: one query (UNION ALL of the place and the discussion) for a page's deleted rows, the senders after each with their first time; a row with `deleted_at` 0 is weighed as deleted now (the confirmation). A later message deleted before it is its own row (`gone_id`), its line asked of the map a level deeper, up to `WS_DELETE_TRACE_DEPTH` (8; deeper counts as a line).
- `ws_message_payloads()` gives every row `trace`; never one the reader deleted for themselves (`ws_message_hides`), also on a sync.
- API: a dry run of `DELETE /workspace/messages/{id}` answers `detail.trace`; WorkspaceMessage has `trace` beside `deleted` (channel and direct reads, sync; `ws_api_messages_present()`).

## What does the delete dialog say?
- `ws_message_delete_check()` answers `trace` beside `kept`; the panel asks `ws_delete_check` before every delete for everyone outside a private channel of one's own.
- With trace: "Delete this message?", no "without a trace" help under Delete for everyone, and the note "Somebody wrote after this message: a line saying it was deleted stays in its place." (`delete_trace`).
- `ws_delete` answers `trace`: the deleter's screen keeps the line at once, emptied as the server sends a deleted row; others get it on the sync.

## What stays as it was?
- Delete for me, the file a task keeps (`workflow/decisions-made-workspace-58.md`), the message tag's "This message was deleted." (`message-reference-tag.md`), webhooks and exports.
- `GET /workspace/directs`' `last_message` keeps only `deleted`: the newest line has nobody after it.

## Tests?
- `tests/workspace_message_delete_trace_test.php`.

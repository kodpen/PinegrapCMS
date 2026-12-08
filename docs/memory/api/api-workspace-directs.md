---
name: api-workspace-directs
description: Direct messages over the API for their two people (GD1, GD2): /workspace/directs, the routes opened per route (ws_direct_api_reach()), sync directs, inbox lines, no MCP tool
---

## Which routes are there? (`includes/workspace/api_direct.php`)
- `GET /workspace/directs` (`workspace.directs.list`): `ws_api_directs_rows()` (`ws_directs_for()`) as `WorkspaceDirect` rows: `channel_id`, `person`, `unread`, `read_only`, `last_message` {id, text (plain), mine, file_name, deleted, at}; a line deleted for everyone or by the person for themselves (Delete for me) comes `deleted` with no text or file (`ws_api_direct_line()`). A talk with no line is not listed; empty while direct messages are off.
- `POST /workspace/directs` (`workspace.directs.open`, `dry_run`): `ws_direct_open()`; 403 while off, 422 on `user_id` when `ws_direct_can_pair()` refuses.
- `GET /workspace/directs/people` (`workspace.directs.people`): `ws_direct_people()`.

## Who may call?
- Only the person's own team devices session (`POST /auth/login`): the three routes call `ws_api_direct_person_only()`, so a key and an OAuth connection get 403, and all carry `'mcp' => false`. Architect's reading (`workspace/direct-messages-scope.md`).

## Which shared routes reach a direct message?
- Those whose handler calls `ws_api_direct_reads_open()` first, which sets `ws_direct_api_reach()` to `ws_api_device_writes_as_person()`; `ws_direct_can_read()` then passes that session (`ws_direct_api_caller_passes()`, pure).
- Reads (GD1): messages list, `messages/{id}/file` and its content, the channel's files.
- Writes (GD2, #14238): post (`workspace.messages.create`: kind `message` only and no `ack`, else 422 "A direct message takes messages only."), edit and delete one's own line, reactions, the read mark (`POST /workspace/channels/{id}/read`).
- Every other route (upload as a new message, pin, highlight, tick, read receipts, Delete for me, tasks…) still answers 404, to the person too; a key or a connection always gets 404. These routes stay MCP tools: an MCP client is an OAuth connection and never reaches one.

## What do the sync and the inbox carry? (GD2)
- `GET /workspace/sync`: `directs`, the list `GET /workspace/directs` gives, for the person's own session only and sent again only when it changed (optional cursor mark `d`, `workspace/workspace-api-sync-inbox.md`); `channel_id` may be a direct message for that session. For a key or a connection `directs` is always null and a direct `channel_id` comes back `gone`.
- The inbox (`GET /workspace/inbox`, its `changed_since`, `/{id}`): a direct message's lines come to the person's own session only. `ws_api_direct_inbox_rows()` drops them for any other caller before `ws_inbox_visible_rows()`, which would mark an unreadable line read and take it off the person's own bell.
- Webhook events stay quiet (`ws_direct_event_quiet()`).

Tests: `tests/workspace_api_direct_test.php`. Related: docs/memory/workspace/direct-messages.md, docs/memory/workspace/workspace-api-callers.md

---
name: api-workspace-directs
description: Direct messages over the API for their two people (GD1): the /workspace/directs routes, the reads opened per route (ws_direct_api_reach()), 404 and 403 for others, no MCP tool
---

## Which routes are there? (`includes/workspace/api_direct.php`)
- `GET /workspace/directs` (`workspace.directs.list`): `ws_directs_for()` as `WorkspaceDirect` rows: `channel_id`, `person` {user_id, name, title, presence, last_seen}, `unread`, `read_only`, `last_message` {id, text (plain, `ws_plain_excerpt()`), mine, file_name, deleted, at}. A talk with no line is not listed; empty while direct messages are off.
- `POST /workspace/directs` (`workspace.directs.open`, `dry_run`): `ws_direct_open()`; checks `ws_direct_on()` (403) and `ws_direct_can_pair()` (422 on `user_id`) above `api_dry_run_stop()` (`found` or `created`).
- `GET /workspace/directs/people` (`workspace.directs.people`): `ws_direct_people()`, the panel's New direct message order.

## Who may call?
- Only the person's own team devices session (`POST /auth/login`): the three routes call `ws_api_direct_person_only()` (`ws_api_own_words_only()`), so a key and an OAuth connection get 403, and all carry `'mcp' => false`. Architect's reading (`workspace/direct-messages-scope.md`).

## How are a talk's lines read?
- Through the channel routes, which open the reads for that session: `ws_api_messages_list()`, `ws_api_files_get()`, `ws_api_files_content()` and `ws_api_channel_files_list()` call `ws_api_direct_reads_open()`, which sets `ws_direct_api_reach()` to `ws_api_device_writes_as_person()`.
- `ws_direct_can_read()` (access.php) passes an API caller only through `ws_direct_api_caller_passes($app, $own_session, $reach)` (pure); `ws_api_channel_or_404()` refuses kind `direct` unless the reach is open. Every other route, the writes among them, still answers 404 for a direct message, to the person too; a key or a connection always gets 404.
- Writes, sync, the inbox: step GD2 (`plans/workspace-api-catch-up-direct.md`). Webhook events stay quiet (`ws_direct_event_quiet()`).

Tests: `tests/workspace_api_direct_test.php` (person, other person, third person, key, connection, a route that did not open the reads). Related: docs/memory/workspace/direct-messages.md, docs/memory/workspace/workspace-api-callers.md

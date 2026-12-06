---
name: workspace-api-catch-up-direct
description: Plan workspace-api-catch-up, the chain GD1 and GD2: direct messages over the API for their two people, from the team devices session only; no key, no connection, no MCP tool
---

## What changes?
- Direct messages were left off the API on purpose (architect 2026-11-29): `ws_api_channel_or_404()` answers 404 for kind `direct`, and `ws_can_read_channel()` refuses every application, the person's own session too. Owner (2026-12-07): they are added.

## Who may call?
- Architect's reading, not the owner's words: only the team devices session of one of the two people (`ws_api_device_writes_as_person()`), reading and writing as that person. An application key and an OAuth connection keep 404, and every route carries `'mcp' => false`: a direct message is two people's private talk, and a direct message with an agent or an assistant is a later plan (`workspace/direct-messages-scope.md`).

## GD1: read
- New `api_direct.php`: `GET /workspace/directs` (the person's talks with the other person, unread count, last line), `POST /workspace/directs` opens the talk with a person (`ws_direct_open()`), `GET /workspace/directs/people` (whom one may write to, `ws_direct_people`).
- The message reads (`workspace.messages.list` and the single read, files) pass a direct message for its two people's own session; everybody else gets 404 as today. A test for each caller: the person, the other person, a third person, a key, a connection.

## GD2: write, sync and inbox
- Posting, editing and deleting one's own line, reactions and the read mark pass the same way.
- `GET /workspace/sync` and the inbox carry direct messages for the person's session. Webhook events stay quiet for them (`ws_direct_event_quiet()`).

## What stays out?
- Closing or deleting a whole talk, a talk of three, a direct message with an agent: as the scope file says.

Related: docs/memory/plans/workspace-api-catch-up.md, docs/memory/workspace/direct-messages-scope.md, docs/memory/workspace/workspace-api-callers.md

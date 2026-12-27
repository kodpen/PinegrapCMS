---
name: channel-memory-api-permissions
description: The memory over the API and MCP: permissions memory:read and memory:write, a person's own memory at /workspace/memory/mine, whose key has none, the pause, the Site Log line
---

## Which permission opens which memory?
- `memory:read` ("Read memory") and `memory:write` ("Write memory"), two rows of the Workspace group in Application Access: the general memory and the own memory of the person the call acts for. Writing takes reading in: a read route names both.
- A channel's memory stays under `workspace:read` and `workspace:write`. An application that holds only those keeps what it had: the channels' records, and the general memory while its owner may post in an agent channel. It meets no person's record (404).
- A route that serves two kinds names the other permissions in `also_scopes` (`api_route_scope()`, `includes/api/scopes.php`; the call, the MCP tool list, the guide and the document ask it), and its handler asks which kind this call may reach.
- Given by hand: `memory:read` is in `api_assistant_scopes_left_out()`, so no assistant's key, consent preset or plugin default holds it. The row says it opens a person's own memory.

## Which routes are there?
- `workspace.memory.mine.list` and `.mine.create` (`GET`, `POST /workspace/memory/mine`; `search`, `tag`, `project`, `expired` as the other lists). One entry is read, corrected and deleted by the routes of every kind (`/workspace/memory/{id}`); `workspace.memory.projects` takes `mine`. An answer's `personal` is true for a person's own.
- A correction names no version it read, as before; a client may send `If-Match` (`api/api-if-match.md`).

## Who reaches what?
- General: with the memory's permission whoever the gate lets in (`ws_memory_can_read()`, `ws_memory_can_write()`); with the Workspace's alone the keeper (`ws_memory_general_can()`): `ws_api_memory_general_reach()`.
- A person's: the person the call acts for, a key's owner or who signed in. Anybody else's is 404, an administrator's key too.
- A key that answers others than its owner has no person's memory: 403 `memory_no_person` on the list, 404 on a record. That is an assistant's application (Claude's, Pinegrap AI's) and any registered agent's (`ws_app_is_agent()`: every kind, paused or in no channel too); `ws_api_memory_answers_others()`. Claude's application keeps its narrower rule for the general memory whatever it holds.
- "Use my memory" off (`ws_profiles.assistant_memory` 0): 403 `memory_paused` for reading and writing alike. Why not an empty list: it would read as "nothing is known" and be filled again. The person's own team devices session goes on.

## What does a write leave behind?
- One Site Log line (`ws_api_memory_log()`): the person, the application, the entry's id and title, added, corrected, removed or moved; never the text; a person's own entry, and one of a channel that is not public, by its id alone. A write that changes nothing, a rehearsal and a team devices session leave none.
- No webhook event tells of a memory, and a person's record writes no note in a channel. What may not be stored is refused by `ws_memory_check()` alone.

Test: `tests/workspace_memory_api_test.php` runs the handlers over the real gate.
Related: docs/memory/workspace/channel-memory-kinds.md, docs/memory/workspace/channel-memory-general.md, docs/memory/workspace/channel-memory.md

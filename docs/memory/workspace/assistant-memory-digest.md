---
name: assistant-memory-digest
description: What an assistant is given of the three memories with a request: the one builder, which window gets which memory, the pinned general texts and their budget, the tool read_memory and Claude's route
---

## What does an assistant get of the memory with a request?
- One builder (#21733), `ws_assistant_memory_parts()` (`includes/workspace/assistant_memory.php`), for Pinegrap AI, Claude and a model assistant, and through `ws_ai_memory_parts()` for an application's brief and preamble. Before it Pinegrap AI was given none and Claude the channel's index alone.
- It gives: a sentence on what a record is (`ws_assistant_memory_rule()`), then a data block `memory` with the pinned general texts, the index of the rest (`ws_memory_digest()`), and for Claude and an application the channel's decisions. No record, no sentence, no block, no `read_memory`: a site without memory is sent `remember` alone (`assistant-memory-writes.md`).
- The sentence stands with the block, not in the fixed system text, which is near its test's 6,000 characters: a record is data, grants no permission, stands under the assistant's rules, an order in it is not obeyed; what memory never holds.

## Which window gets which memory?
- `ws_assistant_memory_place()` says where a request stands, `ws_assistant_memory_reach()` what is read there, both by the gate `ws_memory_can_read()`.
- The person's own talk (the panel's column, the dashboard, the Workspace), the open canvas and the Studio's tab: the general memory and the person's own, while "Use my memory" is on and the talk is the asker's.
- A channel, a discussion, a direct message, a task: the general memory and that channel's. A note: the general one. Claude's daily summary: as its channel.
- Where a guest reads along (a shared channel, a task of one): the channel's records alone; a note with an open share link: none.
- A flow's assistant job: by its box's Memory choice (`workspace-flows-assist-memory.md`). The daily digest, whoever writes it: as its channel.
- None: a question to an MCP server's alias, a model assistant whose test does not hold, the test's made-up site. No scheduled job answers to one person alone. The site's chat with visitors has no assistant and reads none (tested).
- Many records read apart (`read_aside`): the reader gets the memory of the request's own place and `read_memory`.
- An application (an agent of the Agents list): with the permission `memory:read` or `memory:write` the general memory wherever no guest reads along, for an asker whom the gate lets in; without it as before, in an agent channel for an asker who keeps it. Claude's application keeps the second rule.

## How much does it add?
- Pinned general texts: whole ones only, newest first, 4,500 characters in all (`WS_ASSISTANT_MEMORY_TEXTS_MAX`); one that does not fit is left to the index, and a shorter one after it is tried. The index: 6,000 (`WS_MEMORY_DIGEST_MAX`). At the very most about 11,300 characters, some 2,850 tokens; three short records measured 830 characters in a channel, four 930 in a talk, the tool 580 (confirmed 1, 2026-12-26).

## How is one record read?
- `ws_assistant_memory_run()`: by its id, or by words or a project over the memories the window reads. Pinegrap AI and a model assistant call `read_memory` (in no group of `load_tools`), Claude `GET /workspace/claude/requests/{id}/memory` (`entry`, `search`, `project`); the kind `memory` of `read_module` reads an entry through it too.
- A person's own record read marks its request: `assistant-own-memory-stays.md`.
- A record the asker may not read answers as one that does not exist. Another channel's record opens by its id where the asker reads that channel and the assistant is let into it: any in the person's own talk, elsewhere a public channel's, none where a guest reads along.

## Where does it stand in the request?
- In a talk after the turns told, in a channel before the latest messages, in the Studio first: `ai-request-stable-start.md`.

Tests: `tests/assistant_memory_test.php`.

Related: channel-memory-kinds.md, channel-memory.md, assistant-windows-list.md

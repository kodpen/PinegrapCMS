---
name: agent-files-unread-refusal
description: An app agent's first answer is refused with 409 files_unread while its request's files were never fetched; a fetch or the second answer passes
module: ws_file_groups
---

## What is refused, and why?
- `POST /workspace/agent-requests/{id}/answer` of an app agent's own channel request: when the asking message carries files (every file of its group, a voice message left out by `ws_file_group_readable()`) and the agent's key fetched none, the first answer is refused: 409 `files_unread` (#15863, PR #15870).
- Owner (2026-12-17): the first answer is refused. Why: a brief that orders the read (#15838) still rests on the model's attention; an agent answered a PDF it never opened.
- The error names each file as `name (kind, message N; GET /workspace/messages/N/file/content)` and says: read them, answer again, and when a file cannot be read say so in the answer, naming it. Said once a request.
- `no_answer` (closing with an emoji alone) is refused the same way. A dry run meets the 409 without using it up.

## What passes?
- A request without a file to read, a voice request (its words are in the brief), a wake, a task run, a flow job, and the `fail` route.
- A fetch by the agent's key of any of the request's files (`GET /workspace/messages/{id}/file` or `/file/content`) while the agent holds the request (status running): `ws_agent_files_read_mark()` marks it read.
- The second answer, read or not: the agent that cannot read a file says so in it.

## Where is it kept?
- No schema: two marks in `ws_ai_requests.ai_state` beside the progress note, `files_read` and `files_warned` (`ws_agent_files_state()`, written over the state read by `ws_agent_files_mark_write()`, so a note written meanwhile is kept).
- The decision is pure: `ws_agent_files_refusal($files, $ai_state)` in `includes/fn/ws_file_groups.php` gives '' or the error text.
- The files of the message a request answers are not counted: the brief names none of them.

## Does Pinegrap AI hold it?
- Yes, since PP2: its answer is sent back once the same way, naming read_file (`ai-read-file.md`).

## What do agents read of it?
- The answer route's description (and so its MCP tool) names `files_unread (read files)`; its details say what to do.
- The instructions: "A 409 files_unread answer means you answered without reading the request's files: read the files it names, then answer again; if you cannot read one, say so in the answer. It is said once a request." Their version moved with it.

## Where are the tests?
- `tests/ws_file_groups_api_test.php`: the pure function's cases and the route wiring; `tests/workspace_agent_instructions_test.php`: the instructions line.

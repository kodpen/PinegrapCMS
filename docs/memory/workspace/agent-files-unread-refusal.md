---
name: agent-files-unread-refusal
description: An app agent's answer is refused with 409 files_unread, every time, until it fetches a file of the request or says in files_unread why it could not; its messages and polls in that channel wait too
module: ws_file_groups
---

## What is refused, and why?
- `POST /workspace/agent-requests/{id}/answer` of an app agent's own channel request: when the asking message carries files (every file of its group, a voice message left out by `ws_file_group_readable()`) and the agent's key fetched none, every answer is refused: 409 `files_unread`, text and `no_answer` alike. A dry run too.
- Owner (2026-12-27): refused until the file is fetched. It replaces the part of 2026-12-17 that let the second answer pass.
- Why: a brief that orders the read (#15838) still rests on the model's attention; refused only once, an agent could send the same answer again with the file unopened.
- The error names each file as `name (kind, message N; GET /workspace/messages/N/file/content)`.
- While such a request is claimed (status running), the agent's `POST /workspace/channels/{id}/messages` and `/polls` in the request's own channel or discussion answer the same 409 (`ws_agent_files_channel_stop()`). Another channel is untouched; a claim given back, timed out or closed holds nothing.

## What passes?
- One fetch by the agent's key of any of the files, before or after the claim: `GET /workspace/messages/{id}/file`, `/file/content` or `/file/office` (`ws_agent_files_read_mark()`).
- The answer's body field `files_unread` (250 characters): why the files could not be read. A system line after the answer names the agent, the files and the reason (`ws_agent_files_unread_line()`; tags in them are taken out). With `no_answer` the line is written alone.
- The `fail` route, always. A request without a file to read, a voice request, a wake, a task run, a flow job.

## Which files count?
- Those of every message the request asks with, the joined ones of a waiting request included (`ws_agent_request_asking_ids()`), so the brief and the rule name the same files. Not those of the message it replies to.
- The brief's answer lists them in `files` beside `text`, each with `api_url`; `[]` for none.

## Where is it kept?
- No schema: `files_read` in `ws_ai_requests.ai_state` beside the progress note (`ws_agent_files_state()`, written over the state read by `ws_agent_files_mark_write()`).
- The decision is pure: `ws_agent_files_refusal($files, $ai_state, $why)` in `includes/fn/ws_file_groups.php` gives '' or the error text.

## Does Pinegrap AI hold it?
- In its own way: its answer is sent back once, naming read_file (`ai-read-file.md`).

## Where are the tests?
- `tests/ws_file_groups_api_test.php`: the pure functions and the wiring; `tests/workspace_agent_instructions_test.php`: the instructions line.

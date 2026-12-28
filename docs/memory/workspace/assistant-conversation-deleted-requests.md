---
name: assistant-conversation-deleted-requests
description: Which proposals and tool-call inputs a deleted conversation takes with it, and why a lot with no request looks nothing up by the request's number: 0 is a real request_id
---

## Which proposals go with a deleted conversation?
- Those whose line goes (`message_id`), and those of a request that one of the lines asked or that one of them answers (`request_id`), on whatever line they stand, where they were not applied. The input of tool calls (`ws_mcp_calls.arguments`) is emptied by the same condition; the call's row stays.
- `ws_conversation_delete_lines()` builds that condition once, `$of_these`, and leaves `request_id` out of it when the lot has no request.

## Why never `request_id IN (0)`?
- 0 is a real value there, "no request": a change proposed by a job over the API, a page proposal made without a request, a tool run with its form (`includes/workspace/mcp_form.php`).
- Until PR #22496 an empty list became 0. Deleting a conversation with a lot of lines nobody was asked on (a notice, a line sent to nobody) then deleted every undecided proposal of the site that named no request, anyone's, and emptied the input of every form call. An account's deletion, an erasure and the sweep of deleted accounts use the same function. Lost rows cannot be brought back.

## What goes for a tool run with its form?
- It has only the line its answer stands on. Its input is emptied before the lines' numbers are set to 0 in `ws_mcp_calls`; the other way round finds nothing.

## May an empty list be written as 0 elsewhere?
- Only on a column where no row holds 0 (an auto-increment id), or in a read. In a DELETE or an UPDATE on a naming column (`request_id`, `message_id`, `channel_id`, `user_id`) return early, or leave the condition out.

Related: docs/memory/workspace/assistant-conversation-deleted.md

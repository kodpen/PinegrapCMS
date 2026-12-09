---
name: bug-hunt-areas-workspace-delete-trace
description: Bug hunt of the trace a Workspace message deleted for everyone leaves (DT1), 2026-12-09: three faults fixed, what read clean, two decision questions left as bug issues
---

## What was looked at?
- `includes/workspace/messages.php`: `ws_message_delete_check()`, `ws_message_delete()`, `ws_message_delete_traces()`, `ws_message_delete_trace_from()`, `ws_message_delete_traces_map()`, the `trace` of `ws_message_payload()` and `ws_message_payloads()` (hidden rows).
- `includes/workspace/actions.php` `ws_delete_check` and `ws_delete`; `includes/workspace/api_resources.php` `ws_api_messages_delete()` and `trace` of `ws_api_message_present()`; the route text in `includes/workspace/api.php`.
- `assets/js/workspace.js`: the message list's loop, `lastShown()`, `removeMessageNode()`, `replaceMessage()`, the sync's new and changed messages, and `deleteMessage()` (the delete dialog). Rule: `workspace/message-delete-trace.md`.

## What was fixed?
- An MCP agent's answer is stored under the asker's name (`mcp_agent.php`), so when the asker deleted the question the agent had answered, the answer was taken for the asker's own line and the question went without a trace. The map now marks such rows `answer` (an answered `ws_ai_requests` row, `agent = 'mcp'`) and `ws_message_delete_traces()` counts them.
- The deleter's own screen drew the line "This message was deleted." from its copy, still carrying the reactions, discussion bar, quotes and the assistant's cards until the next sync. `deleteMessage()` now empties them as the server does for a deleted row.
- The API route text of `DELETE /workspace/messages/{id}` still said the channel always shows "message deleted"; it now names `trace`. A dry run answers `detail.trace`, as the panel's `ws_delete_check` does.

## What read clean?
- The time rule (`created_at <= deleted_at`, the second of the delete counts), the start moment `ws_delete_trace_from`, hidden rows never carrying `trace`, a staff delete, an agent's own delete, the discussion opened on the message, groups of files (members drawn in the head), the sync's new and changed rows, the "New" line count.

## What was left, and why?
- #14701: a later message itself deleted for everyone before the delete still counts as somebody else, so a message that was the last one on screen leaves a line. Whether it counts is a rule for the architect.
- #14702: the guest page reads only rows with `deleted_at = 0`, so a guest never sees the line. The rule names the channel, the discussion panel and a direct message only; a decision for the architect.
- A reply's quote of a message whose line stays reads "An earlier message" and does not jump to the line: `messageNode()` lay outside the hunt's part of `workspace.js`, and the quote still reads true.
- In a private channel of one's own the dialog asks nothing, as the rule says, though an agent's answer after the message leaves the line.

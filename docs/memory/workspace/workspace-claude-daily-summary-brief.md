---
name: workspace-claude-daily-summary-brief
description: The brief of Claude's daily summary (no message asked), its tries in a day, and why the routine's text names no GET /meta (#15392)
---

## What does the summary's brief say?
- `GET /workspace/claude/requests/{id}/brief` of a summary request (`ws_claude_is_summary_request()`, `message_id` 0 and the mark) answers with the channel's words, the people, the channel's memory and `ws_claude_summary_instruction()` as the request block (`ws_claude_summary_brief_parts()`), in the site's language. No message is read.
- `ws_ai_briefing()` takes the summary in a branch of its own (Claude only) before the channel branch, which reads `ws_message($row['message_id'])`.
- Symptom it fixed (#15392): the brief answered 409 closed "The message that asked was deleted.", the routine could not go on, and after `WS_CLAUDE_STALE` the watchdog failed the request with "Claude did not answer in time.", the line the Assistant card showed. The digest was never written.

## How often is it tried in a day?
- `ws_claude_summary_queue()` counts today's summary requests in two parts: waiting or answered (`queued`, `sent`, `running`, `answered`) stops it; `failed` and `cancelled` are tries.
- `ws_claude_summary_due()` queues another while fewer than `WS_CLAUDE_SUMMARY_TRIES` (3) have failed today. Before #15392 a failed one stopped the day.

## Why does the routine's text not name GET /meta?
- The key's scopes (`ws_claude_required_scopes()`) hold no `meta:read`, so the call was refused. The text now names the context, task and refs routes and "the site's record endpoints the key may read".
- Why not a new required scope instead: a new required scope makes `ws_claude_missing()` stop every connected site's Claude until its key is made again.

## Tests
- `tests/workspace_claude_summary_test.php`: the brief's parts and its branch before the message read, the tries, the routine's text against the scopes.

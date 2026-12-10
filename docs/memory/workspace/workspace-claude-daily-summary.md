---
name: workspace-claude-daily-summary
description: The daily summary Claude writes for the dashboard's Assistant card: its setting, how its request is queued and told apart, where the card finds the message, why config holds no message id
---

## What is it? (N11c, #5080)
- At the hour of the daily digest's row (Site Settings › Assistants and agents › Daily digest, `workspace-daily-digest-setting.md`), when that row is on and "Written by" is Claude, Claude writes three lines on what is waiting into the row's channel; the new dashboard's `ai` card shows them as its daily digest (`ui/dashboard-v2-ai-card-digest.md`). Off by default; architect issue #5014.
- `ws_claude_summary_config()` reads the digest's row (`ws_digest_config()`): hour `WS_CLAUDE_SUMMARY_OFF` when the digest is off or written by Pinegrap AI. Until DD1 (2026-12-10) the hour and channel were two selects on Claude's row, stored in `config.ws_claude_summary_hour` / `_channel_id`; the first read of the digest copies them and they are not read again.
- The dashboard card shows it only to people who read its channel; it finds today's by the newest marked request in the digest's channel.

## How is it queued and answered?
- `ws_claude_tick()` (hourly job and screen opens) calls `ws_claude_summary_queue()`: once the hour has passed today and no summary request exists since midnight, it inserts one `ws_ai_requests` row: the channel, `message_id` 0, `note_text` = `WS_CLAUDE_SUMMARY_MARK`, `requested_by` = the owner of Claude's application. It runs through `ws_claude_dispatch()` like any request, so the daily allowance and the hold apply.
- `ws_claude_is_summary_request()` tells it apart (no message, note, task or page, and the mark); Pinegrap AI's digest carries the same mark with agent 'ai' (`workspace-daily-digest-ai.md`), so a query for Claude's keeps `ws_claude_only()`. The API shows it with `summary: true` and `message.text` = `ws_claude_summary_instruction()`; the routine's instructions say to answer with text only. The answer mentions nobody and refuses tasks and changes.

## Why is there no message id column?
- #5014 decided three `config` columns; the third (`ws_claude_summary_message_id`) took `config` past the room `tests/innodb_test.php` keeps for MySQL 8.0 (ten long columns). The card reads the latest answered summary request's `reply_message_id` in the chosen channel instead (`ws_claude_summary_config()`), so a summary from a channel chosen before is not shown. After 11.0.145 the room left is 1 byte: the next `config` column has to go to a table of its own.

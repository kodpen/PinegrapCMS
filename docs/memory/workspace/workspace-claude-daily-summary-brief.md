---
name: workspace-claude-daily-summary-brief
description: Claude's daily digest (DG3): its brief carries the digest's sheet and Pinegrap AI's rules, an empty sheet asks nothing, what Claude's key may be told, its tries, why no GET /meta
---

## What does the brief say?
- `GET /workspace/claude/requests/{id}/brief` of a summary request (`ws_claude_is_summary_request()`): the people, the channel's memory, the channel's words, the moment, then the request block and below it the data block `digest sheet` (`ws_claude_summary_brief_parts()`, includes/workspace/claude.php). No message is read.
- The request block is `ws_claude_summary_instruction()`: `ws_digest_ai_ask_lines()` and `ws_digest_ai_rule_lines()`, the same lines Pinegrap AI's instruction is made of (`workspace-daily-digest-instruction.md`): at most five lines, no counting line, each ending with what to do. Change a rule there, for both.
- The sheet stands outside the request block: the routine is told that only the request block says what is wanted.
- `message.text` of the request (`ws_claude_summary_text()`) only points at the brief, so a list of requests gathers no sheet.
- Before (until DG3) Claude was asked for "exactly three lines" and counted orders, tasks and visitors itself (`workflow/decisions-made-product-275.md`).
- `ws_ai_briefing()` takes the summary in a branch of its own before the one that reads `ws_message()`; without it the brief answered 409 "The message that asked was deleted." and the digest was never written (#15392).

## Whose rights is the sheet read with?
- The owner of Claude's application (`requested_by`), narrowed to Claude's key and channels: `includes/workspace/digest_claude.php`. `ws_digest_sheet()` and `ws_digest_sheet_topics()` take the writer (`ai` or `claude`); Claude's gates read `ws_claude_app()` scopes and `ws_claude_channel_allowed()`, never Pinegrap AI's.
- A key without `orders:read` gets no order rows, and so on by kind (`ws_digest_claude_readable_types()`). The four required scopes give tasks, approvals, e-mail and flows.

## What happens on a quiet day?
- `ws_claude_summary_queue()` gathers the sheet on every try, the first and a retry. Empty: no request, no run, and the day is marked quiet as for Pinegrap AI (`workspace-daily-digest-sheet.md`); a marked day gathers nothing.
- No topic readable: the request is kept as `failed` with the reason and starts no run; the Assistant card shows it.
- A request that waited through a daily limit is looked at again when a run claims it: nothing left answers 409 `closed`, closes it (`ws_digest_claude_close()`) and marks the day; the routine skips a 409.
- Settled between claim and brief: the brief says to close with `{"no_answer": true}`.

## How often is it tried in a day?
- `ws_claude_summary_queue()` counts today's requests in two parts: waiting or answered (`queued`, `sent`, `running`, `answered`) stops it; `failed` and `cancelled` are tries, at most `WS_CLAUDE_SUMMARY_TRIES` (3).

## Why does the routine's text not name GET /meta?
- The key's scopes (`ws_claude_required_scopes()`) hold no `meta:read`, so the call was refused.
- Why no new required scope: it makes `ws_claude_missing()` stop every connected site's Claude until its key is made again.

## Tests
- `tests/workspace_claude_summary_test.php`: the brief with a full and an empty sheet, the shared rules, a quiet day, Claude's gates, the tries, the scopes.

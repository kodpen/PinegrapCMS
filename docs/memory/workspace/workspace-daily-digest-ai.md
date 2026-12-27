---
name: workspace-daily-digest-ai
description: The daily digest Pinegrap AI writes (DD2, DG1): when ws_ai_tick() queues it, in whose name, five lines as posted, where a failure stays
---

## When is it queued?
- `ws_digest_ai_queue()` (`includes/workspace/digest_ai.php`), called by `ws_ai_tick()` (screen opens) and `ws_ai_job()` (hourly job, so a site nobody opens still gets it), the way `ws_claude_summary_queue()` queues Claude's summary.
- Due (`ws_digest_ai_due()`): the Daily digest row on, "Written by" Pinegrap AI, a channel, a topic, the hour reached in the site's zone, and no Pinegrap AI request with the mark since midnight, in any channel or state. Pinegrap AI must be enabled and ready.
- Then the site gathers the sheet (`workspace-daily-digest-sheet.md`): nothing on it queues nothing, and the day is marked quiet in the row.
- One screen at a time (`ws_digest_queue_once()`, a database lock; Claude's summary too): two opened at the hour had queued two digests.
- A failed or cancelled digest is not asked again that day; Claude's summary asks again (`workspace-claude-daily-summary-brief.md`).
- The row: one `ws_ai_requests` row, `agent` 'ai', `message_id` 0, `note_text` = `WS_CLAUDE_SUMMARY_MARK`, the digest's channel. `ws_digest_ai_is_request()` tells it apart; Claude's summary is the same shape with agent 'claude'.
- Why: plan `assistant-daily-digest` step DD2 (owner 2026-12-10, `workflow/decisions-made-product-201.md`).

## In whose name is it asked?
- `requested_by` is the administrator who switched the digest on: `by` in the `ws_daily_digest` JSON row (`workspace-daily-digest-setting.md`). Every tool answers only what that person may read.
- A digest switched on before `by` was kept (DD1 sites) is asked in the name of the owner of Pinegrap AI's application (`ws_digest_ai_asker_id()`), until an administrator saves the row.
- Everybody who reads the channel sees the lines, as the row's help line says.

## What is it told, with which tools?
- The memory its channel's place reads (`assistant-memory-digest.md`), then the sheet and the rules of a line, through the reading tools only: `workspace-daily-digest-instruction.md`.

## How is it posted?
- `ws_ai_finish_answer()` skips the task and "claims done" nudges; `ws_ai_deliver()` hands it to `ws_digest_ai_deliver()`: `ws_digest_ai_text()` takes mentions out (every `<@…>` tag, @everyone, @herkes, a typed @name's @ made ＠) and keeps at most 5 non-empty lines; posted as the application's owner (or the asker, `ws_assistant_writer()`) under no message, with no mention and nothing proposed; Site Log "Pinegrap AI wrote the daily digest in #channel".
- A failure posts nothing in the channel (`ws_ai_finish_fail()`): the reason stays on the request; the Assistant card shows it (`ui/dashboard-v2-ai-card-digest.md`).

## What does it cost?
- Through `ws_ai_kick()` like any request: the hold applies, its tokens count in the licence's daily counter (`workspace-ai-token-counter.md`). A quiet day costs nothing.

## Tests
- `tests/workspace_digest_ai_test.php`: due, the request, the asker, the tools, the instruction, the lines. `tests/workspace_digest_test.php`: `by`.

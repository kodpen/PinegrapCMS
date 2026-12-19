---
name: assistant-talk-told-hunt
description: Bug hunt of what Pinegrap AI and Claude are told of a talk (assistant_talk_told.php): what was checked, what was fixed, what was left
---

## What was fixed?
- read_talk and Claude's `GET /workspace/claude/requests/{id}/talk` with a place's words: a read looked through the 200 newest rows only and answered `more: false` when fewer than 20 matched, so a line asked on that place longer ago was never reached. Now a full page answers `more` and `before` its oldest row (`ws_talk_read_next()`). Symptom: "read_talk place=Orders" found nothing although older Orders lines were in the talk.
- `/autocompact` with no value, after the site's "largest context" was lowered below the person's kept value, answered "The most allowed here is … tokens; set to that." though nothing was set. Now that text is only for a value just set; shown, it reads "Compresses by itself at {limit} tokens." with the limit in use.
- `/autocompact 1000.5` set 10,005 tokens and `/autocompact 50,00` 5,000: every separator was stripped. Now a separator counts only between groups of three digits, else the bad-value answer (#16840).
- Tests: `tests/workspace_assistant_talk_told_hunt_test.php`.

## What was checked and found right?
- Another person's line is never a turn nor read (`ws_talk_turns()`, `ws_talk_read_pick()`); the request's own question and later lines are filtered by id; lines before the last New conversation are cut by `ws_channel_floor()` in `ws_talk_lines()`; the replied-to line is told however old, by design (`assistant-talk-line-bar.md`).
- Cuts use `mb_substr()` (no split letter); text is plain from `ws_ai_text()`.
- Limit: under 1,000, non-numbers and over 9 digits refused; site cap under 1,000 gives a 1,000 ceiling; retried call halves; Context percent floored, capped at 100, amber from 80, limit never 0.
- Read refusals: 404 for another asker or a channel not remembered, 409 once closed; `before` is scoped to the talk and the floor by SQL.
- Compress twice gives one mark; the mark only moves forward (GREATEST).

## What was left?
- Compress while a request is open counts the open question as one of the newest 2 kept whole, so the open request is told one whole turn: left, harmless.
- An answer whose reply line was deleted reads "(no answer)": left.
- `ws_talk_limit_parse()` and `ws_assistant_use_cap_input()` (`assistant_use.php`) now apply the same three-digit-group rule with their own copy of the pattern; a shared helper in `includes/fn/` would be natural: left.

---
name: workspace-ai-allowance-refusal
description: What a Pinegrap AI request does when the gateway refuses a call for the licence's allowance (429 quota_exceeded): each reason, the hold, the translated sentence, the answer already written (#17155)
---

## How is the refusal recognised?
- HTTP 429 with `error.code` `quota_exceeded` and `error.reason` `daily_tokens_used`, `month_budget`, `call_too_large` or `calls_running`; the `Retry-After` header (seconds, last header block, at most 31 days) says when it renews. `ws_ai_quota_refusal()`, pure, in `includes/workspace/ai.php`.
- Any other 429 (no code, an unknown reason) is still a passing fault: 60 s hold, an attempt counted.

## What does each reason do?
- `daily_tokens_used`, `month_budget`: every request is held until `Retry-After` (3600 s when missing) and every waiting one is closed at once (`ws_ai_quota_close_waiting()`); no three tries. After a spent day the Site keeper's own go on while it has an extra allowance (`site-keeper-gateway-mark.md`). Before, each try was a fault and the request failed after three with "Pinegrap AI could not be reached or took too long to answer."
- `call_too_large`: that request alone is closed (`ws_ai_quota_step_end()`), nothing held.
- `calls_running`: a hold of `Retry-After` bounded to 5-60 s; the attempt counted for the call is given back, so it never gives the request up.

## What does the asker read?
- `ws_ai_quota_sentence()` in the panel's language, e.g. "Today's Pinegrap AI allowance is used up. It renews at 00:00." (time = now + Retry-After, site time zone and clock); the month's is "This month's Pinegrap AI budget is used up." with no date. `ws_ai_http_error()` returns it, so the Studio's site run and every `pg_ai_chat()` caller show it instead of "Pinegrap AI answered HTTP 429." with the gateway's English.
- The gateway's English goes to the Site Log ("Pinegrap AI refused a call for the licence's allowance: …").
- While held, a waiting request's line (`ws_ai_request_state()`) is "Waiting: <hold reason>. Next try: <time>." (`ws_time_label()`: the day too when it is not today), the request taken before the hold included, never "Pinegrap AI is working on it".
- A request asked during the hold waits, then runs: at the hold's end, or earlier when the day's allowance was raised (`workspace-ai-allowance-asked-again.md`).

## How long do the settings say it?
- Pinegrap AI's drawer and the list of MCP servers show the day's sentence until its hold is over (`ws_ai_error_now()`, #23921); a failed call and the month's budget are shown until a call is answered.
- A job that fails after the day turned is no more "out of tokens" by the count of the day before (`ws_assist_tokens_spent()` with the time).

## What happens to an answer an earlier step already wrote?
- `ws_ai_written_answer()` reads the words of the conversation's last model turn (not tool calls written as text); `ws_ai_quota_close()` delivers them through `ws_ai_deliver()` instead of failing. Seen on dev 2026-12-20: a direct-chat answer written in the first step was lost when the next step was refused.

## What is tested and what not?
- `tests/workspace_ai_allowance_test.php` on stand-in 429s of each reason, with and without Retry-After.
- A real used-up allowance was not reached in CI or a sandbox.

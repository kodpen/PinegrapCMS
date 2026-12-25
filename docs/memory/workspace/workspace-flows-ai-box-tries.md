---
name: workspace-flows-ai-box-tries
description: Why an Ask Pinegrap AI box of a flow waited: each call that gave no answer stays named in the run, a call cut off before it could say anything, a late answer kept, and when the next box starts
---

## Where does a run say why its Ask Pinegrap AI box waited for hours?
- After the box's own sentence, for whoever may change the flow: "Pinegrap AI answered. Calls without an answer: 14:02: …; 15:00 to 23:00, 9 times: …" (run view, API, the assistant's run reading). Others read the plain sentence only. While the box waits the list shows once there are two calls or more: the last one is the waiting sentence itself.
- Kept as `tries` in the box's `result.data` (`at`, `last`, `count`, `why` cut to 200 characters; `ws_step_ai_tries_add()`): the same reason in a row is one line with a count, at most 8 lines (the first and the newest stay). An array, so no later box and no API output reads it. No schema.
- Added by `ws_flow_text_with_reason()`, never stored in the sentence of a settled box: a later box can fill that sentence (`{{node.<id>.text}}`) into a customer's e-mail. A box already waiting when the site is updated gives its old sentence as the first line.
- An answer that stopped at 4,000 tokens and cannot be read says so, not "could not read" (`ws_step_ai_unread()`).
- Before (#18759, PR #18763) the last sentence wrote over every earlier one, so a nine-hour wait could not be explained afterwards.

## What when a call ends before it can say anything?
- `asked` (when the call was queued) stands in `result.data` until the call settles or refuses. Still there at the next look, it becomes the line "The request ended before the answer was kept.": the web server or PHP cut the request, or the database was gone.

## Why was an answer lost although Pinegrap AI gave it?
- A model takes a minute or more; a database with a short `wait_timeout` closes the idle connection meanwhile. The write after the answer failed, the answer and the reason were both lost, and each hourly look did the same. `ws_ai_http()` now calls `pg_db_guard_wait_back()` after a chat call (`platform/senders-wait-for-database.md`).
- In `workspace_recurring_job.php` nothing had loaded `includes/translate/engine_ai.php`, so the look of a waiting box ended there with "undefined function pg_ai_chat()" and only a request that had loaded it could be answered; `ws_step_ai_call()` loads it itself since PR #18816 (seen on a sandbox).
- Reproduced on a sandbox with `wait_timeout` 3 s and an answer after 6 s. That this was the cause on the site of #18759 is not proved; its next long wait names the reason.
- A model assistant's call (`ws_model_http()`) does not wait: it runs under a `GET_LOCK` a new connection would not hold.

## How often is it asked again, and when does the next box start?
- Hourly until the deadline ("Hours to wait for the answer"). A refusal that holds Pinegrap AI back for less (a busy or briefly down service: 15 to 60 seconds) is followed after that wait, for the first five calls of a box (`ws_step_ai_soon_look()`, `WS_STEP_AI_SOON_MAX`); then by the hour, so a service down all day is not called every minute.
- The box after it starts at the next general job tick or while somebody has the run open, so a few minutes may lie between them.

## Tests?
- `tests/workspace_flow_ai_box_test.php` (`…_tries_*`), `tests/sender_waits_for_database_test.php`.

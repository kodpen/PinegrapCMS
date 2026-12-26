---
name: workspace-flows-assist-jobs
description: Jobs of the flow box "Complete with an assistant": start, gate, brief, tools, change limit, settling, outcomes, values, recheck
---

## Where is it?
- `includes/workspace/assist_jobs.php` (prefix `ws_assist_`), loaded after `flow_assist_box.php`; tests `tests/workspace_flow_assist_jobs_test.php`. The box: `workspace-flows-assist-box.md`; a list: `workspace-flows-assist-list.md`; the card: `workspace-flows-assist-card.md`.

## How does a job start?
- `ws_step_run()` (steps.php) calls `ws_assist_job_start()`. It refuses without the tables or with an assistant not allowed in the report channel; a job of the same box still open: `workspace-flows-assist-queue.md`.
- It writes the job (`config`: settings as filled, limits included, + `token_budget`, `memory_max`, `box_title`, `flow_name`); `ws_assist_job_begin()` posts the work card (`message_id`), one `ws_ai_requests` row (`assist_job_id`, asked by the run's actor in the report channel, `message_id` 0), puts the step waiting on `assist:<job id>`.

## What does the gate answer?
- `ws_assist_gate($job, $type, $action, $id)`: the actor's rights, the "Do not touch" lists, the box's areas and narrowing (`ws_assist_job_settings()`) and the site's `ceiling`, by `ws_assist_gate_answer()` (`workspace-flows-assist-areas.md`). `apply`: `workspace-flows-assist-applies.md`. A refusal answers the model, logs `refused`.

## What does the loop do for a job? (`ai.php` branches on `assist_job_id`)
- `ws_ai_start()` → `ws_assist_start()`: own system prompt, brief (`ws_assist_brief()`: instruction plain, memory as data), `state.changes_max`; `ws_assist_turns()`.
- Memory: `ws_assist_memory_entries()` (live entries the actor reads) cut by `ws_assist_memory_text()`: whole entries headed `## title` while they fit.
- Tools (`ws_assist_job_tools()`): answer, fail, search_records, read_record, propose_change (what the areas propose, else none; `rule`: `workspace-flows-assist-diff.md`), ask_question (`ws_assist_tool_run()`), readings (`workspace-flows-assist-reading.md`). A read writes the item; ask_question marks it `question` (`{text, choices}`).
- Limit: `ws_assist_change_refusal()` against `changes_max` (the box's, capped by the site's day, `ws_assist_changes_cap()`; logs `stopped`); `ws_ai_propose_change()` reads `state.changes_max`, `ws_ai_deliver()` checks ten at a time (`ws_assist_changes_input()`).
- `ws_ai_deliver()` hands a job's answer to `ws_assist_deliver()`: no reply; proposals stored under the card (`ws_changes_store()` writes `assist_job_id`), the request answered with the card's id, `ws_assist_answered()` (→ `summary`). A failure: `ws_ai_finish_fail()` → `ws_assist_request_failed()`. Both put its tokens on its item and job.

## How does it settle?
- `ws_assist_job_settle()`: an open request waits; pending changes or open questions (`workspace-flows-assist-answers.md`) make it `waiting` until now + `closes_in` hours; else outcome `ws_assist_outcome()`: failed (request failed, not stopped), changed, question, partial (a `stopped` log line: change limit, time, token budget, or tokens, `ws_assist_tokens_spent()`), rejected (proposed, none applied), nothing.
- Decisions tell the job (`ws_change_told_job()`); who decides: `workspace-flows-assist-deciders.md`.
- Values: `ws_assist_result_data()`, 16 outputs, 50 items, 16 KB; `card`: its message id.

## What does the hourly look do?
- `ws_flow_step_recheck()` → `ws_assist_recheck()` by `ws_assist_recheck_verdict()`: a request never taken up in the job's `time` (Longest time) fails the job (stale); one still running past it logs `stopped` (time) and ends `partial`; past `decide_until` `ws_assist_decide_close()` applies or closes the pending proposals ("When the time ends").

## What else?
- Log: one JSON line each (`ws_assist_log_line()`), appended by one `CONCAT` update touching the card; past 500 lines / 64 KB the oldest read and skipped lines fold (`workspace-flows-assist-record.md`).
- Tried again: `workspace-flows-retry-waiting.md`. Non-editors read "The assistant's job ended.".

---
name: workspace-flows-assist-fallback
description: "If it does not answer" of the assistant box (fallback): when a job's own request is silent past its minutes, the hourly look hands the job once to a second assistant from the record it stopped at
---

## Where is it?
- `ws_assist_fallback_*()` in `includes/workspace/assist_second.php` (AB24); the keys and the Job tab's field: `workspace-flows-assist-second.md`.

## When does a job pass to the second assistant?
- `ws_assist_fallback_due()`: the job's own request (not an answer, a reply on the card or a review) is still queued, sent or running `after` minutes after it was written, and the job never passed before. `ws_assist_fallback_schedule()` brings the step's `wake_at` forward to that moment (from `ws_assist_request_add()`, `ws_assist_job_go()` and the hourly look).
- `ws_assist_fallback_run()` in `ws_assist_recheck()`: the request is cancelled, `assistant` and `config.assistant` become the second (`config.passed` {from, to, at, names}), the token budget is fixed again for it, the card's message is sent by the second's writer, a log line `passed` is written, and the request is written again for the second; a list's item keeps its place (its `request_id` moves) and later records go to the second.
- One the report channel no longer allows is not tried: `passed.refused`, a `refused` line, the job waits for the first.
- Card line and record: "The job passed from Pinegrap AI to <name> at 09:15." Only once a job.

Related: docs/memory/workspace/workspace-flows-assist-second.md, docs/memory/workspace/workspace-flows-assist-jobs.md

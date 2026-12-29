---
name: assistant-requests-carried-on
description: Who goes on with a job's request nobody's screen carries: job.php in every tick, before the job it hands out; its budget, waiting is no failure, time at work, one carrier, measured times
module: cron
---

## Who carries a request on?
- `job.php` in every tick (`includes/workspace/assist_carry.php`): `ws_requests_carry_first()` after its parts and before the scheduled job it hands out (`platform/scheduled-job-order-assistant-first.md`). Where that did not come to it, the shutdown handler of `ws_requests_carry_later()` does it after that job. Once a tick, oldest request first, by `ws_ai_kick()`.
- A keeper's wake due in a tick has its box run in the same tick (`ws_requests_keeper_boxes()`).
- For Pinegrap AI and the model assistants. Claude and application agents work elsewhere.
- `ws_assist_kick_later()` and `ws_ai_job()` leave the work to it when they run under `job.php`. `workspace_recurring_job.php` on its own crontab line carries on itself.
- Before: 20 s in the tick that started the run, then only the Workspace's scheduled job. A site whose list does not name that job (a new site's does not) never ended a run, and a wait of 15 minutes failed it.
- No site's list of jobs was changed (Architect, 2026-12-28).

## How long may a tick call?
- `ws_requests_carry_budget()`: begins calls for half of what the server leaves, at most 240 s (command line) or 20 s (web); none with less than 5 s.
- `ws_ai_kick()` ends after twenty calls of an assistant whatever time is left; `ws_requests_carry()` begins another round while the last one moved something (`ws_requests_stand()`), so a run of 40 calls is not cut in two.

## Is a waiting request a failure?
- No. `ws_request_waits_carrier()`: no call begun, or a job's call that was cut off, waits for the next carrier, up to a day without a step; both watchdogs ask it. The job's record says "Waits for the next scheduled run" (`waits_tick`).
- A call cut off or refused three times ends the request (`ai_attempts`), as before. A person's question whose call hangs is still given up after 15 minutes.

## What ends a run?
- Its calls, its tokens and its time at work. `ws_request_worked()` adds each step's seconds to the job's config (`worked`, and `worked_last` for the newest request); "Longest time" is held against that, not the clock (`ws_assist_recheck_verdict()`; `ws_assist_time_used()` for a list and a trial).
- "If it does not answer" passes no job on while its assistant answers (`ws_assist_fallback_due()`).

## Can two carriers meet?
- No: the assistant's lock (`run_lock.php`). A second tick, the scheduled job or a screen finds it held and leaves. Tried with three callers: eight calls for eight steps (confirmed 1, 2026-12-28).

## When is nothing carried on?
- In maintenance mode, on a demonstration site, while the software is being updated (`ws_requests_carry_may()`). A person's own open screen still asks. A paused keeper stops before its next call (`ws_keeper_job_stop()`).

## What else came to `job.php`?
- `ws_carry_upkeep()`: a write cut off half-way, the Site keeper's notebook, the look back at mended pages; every ten minutes at most, and only when `workspace_recurring_job` has not run for twenty.

## How long does a run take?
- Tried with a stand-in of 8 s a call and a run of 8 calls, `job.php` from the command line. (confirmed 1, 2026-12-28)
- No time limit: 65 s in one tick, with cron each minute, each 5 minutes, each hour and with a new site's list alike.
- A host that ends PHP after 30 s: two calls a tick, four ticks. 3 minutes with cron each minute, 15 with each 5 minutes, 3 hours with each hour.

Tests: `tests/workspace_assist_carry_test.php`.
Related: docs/memory/workspace/workspace-ai-call-timeout.md, docs/memory/workspace/site-keeper-proofs.md

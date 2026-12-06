---
name: workspace-flows-assist-queue
description: "If the job before is still running" of the assistant box: Skip this time, or Queue this run (a queued job, ws_assist_queue_next(), the job's start split in begin, wait and go)
---

## What do Skip and Queue do?
- Skip (default): a run reaching the box while a job of it holds the box ends on nothing, as before (`ws_assist_busy_settlement()`).
- Queue: the job is written `queued` with `started_at` 0 and no card, log line `queued` ("Queued behind the job before it"), and the step waits on it. `ws_assist_queue_next()` starts the oldest queued job of the box (claimed `AND status = 'queued'`) once no job holds it: after a job ends (`ws_assist_job_settle()`), after a cancelled run's jobs end, and on the hourly look. One that cannot begin settles its step and the next goes.
- `ws_assist_job_start()` writes the job; `ws_assist_job_begin()` posts the card and writes the list or the request; `ws_assist_step_wait()` puts the step to wait; `ws_assist_job_go()` hands the first record over.

Related: docs/memory/workspace/workspace-flows-assist-limits.md, docs/memory/workspace/workspace-flows-assist-stop.md

---
name: workspace-flows-assist-stop
description: How a job of the flow box "Complete with an assistant" stops: the card's Stop, Site Settings' Stop all, a request not taken up, the run cancelled or ended, a record handed over once
---

## What does Stop do?
- `ws_assist_card_stop()` → `ws_assist_job_stop($job, 'person', $by)`: queued items become `left`; a request the assistant has not taken up (`queued`) is cancelled by `ws_assist_requests_cancel()` ("The job was stopped before the assistant took it up."), its list item `left`; a request at work finishes. Then `ws_assist_job_advance()` ends the job when nothing is in hand.
- Before the bug hunt of 2026-12-04 a single job's queued request ran in full after Stop.

## What does Site Settings' "Stop all" do?
- Stops every queued, running and waiting job at once: `ws_assist_site_stop_all()` (`workspace-flows-assist-site-card.md`). A running job as Stop above; a queued or waiting one through `ws_assist_job_end_with_run($job, 'person', $by)`, outcome `partial`, log `stopped` why `person` with `by`.
- A run of the Site keeper that a ceiling cut is not gone on with (`site-keeper-carry-refused.md`).

## What happens to a job when its run ends?
- Cancel ends the run's jobs: `ws_assist_jobs_end_with_run()` from `ws_flow_run_cancel()` and `ws_flow_runs_cancel_ids()` (a deleted flow). The hourly look does the same for a run that ended otherwise (`ws_assist_recheck()`).
- `ws_assist_job_end_with_run()`: status `stopped` (once: only from queued/running/waiting), the request not taken up cancelled, queued items `left`, log `stopped` why `run` ("The run was cancelled." on the card). Proposals already made stay pending and keep their buttons until the decision time ends, then they close ([[assist-stopped-job-closes]]).

## Does an old open job still block the box?
- No. `ws_assist_job_start()` reads the box's open jobs with their run's status; `ws_assist_job_holds_box()` keeps the box busy only while that run is running or waiting, else the job is ended there and the new one starts.
- Symptom it fixed: a run cancelled while its job worked left every later run of the box ending "A job of this box is still open, so this run started none.".

## How is a record handed over once?
- `ws_assist_job_advance()` moves the item `queued` → `running` with `AND status = 'queued'` before it writes the request; a second caller that loses the claim returns.

Related: docs/memory/workspace/workspace-flows-assist-jobs.md, docs/memory/workspace/workspace-flows-assist-list.md, docs/memory/workspace/workspace-flows-assist-card.md

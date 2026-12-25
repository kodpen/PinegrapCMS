---
name: workspace-flows-records-edge
description: Where the window of "Only records new since the last run" opens: which earlier start counts, a run cleared 30 days after its end (monthly or yearly digest), a pause, a new version, Run now, Try
---

## Where does the window open?
- At the start of the newest earlier anchor run that counts, in; it ends at this run's start, out. One function finds it for a run and for Try: `ws_flow_records_from()` (`includes/workspace/flow_records.php`).
- A start counts when its flow run is done or open (`ws_flow_records_counted()`). The flow run is found by the `sched_run` of its context, or an old start key `sched:<id>`. A run that failed, was cancelled or started no flow leaves its records to the next.
- Architect (2026-11-16): no earlier counted run: the window opens at the run's version's `published_at`; after a long pause it opens at the last counted run (50 records at most).

## What if the earlier run was cleared?
- `ws_flow_runs_sweep()` clears a flow run 30 days after it ended (`WS_FLOW_RUNS_KEEP`). The anchor's own row in `ws_scheduled_runs` is never cleared: only a scheduled message's rows are deleted, when it is posted or deleted.
- So a start older than that whose flow run is gone counts when its own row ended done (`ws_flow_records_swept()`). Before #19183 it read as one that started nothing, and a digest sent monthly, every two months, yearly or after a pause sent everything since the flow was published.
- A converted action's row reads skipped when a Condition of its flow left on no; its line `flow` followed by `rules` says the run was done, so it counts too.
- A run of a flow that failed or was cancelled and is cleared cannot be told from one that sent: at worst its records are not sent again after a month.

## Which starts are read?
- As many as needed, 100 at a time (`WS_FLOW_RECORDS_RUNS`), without the starts that started nothing (skipped or refused). Before #19183 only the newest 100 were read: an hourly flow whose owner was disabled for five days sent everything since its publication.
- Runs another flow started have no anchor run and are left out by the query, so many of them do not hide the last start at a time.
- Run now counts as any start. A new version published in between moves nothing: the anchor row and its runs stay (`ws_flow_anchor_sync()`).

## Tests?
- `test_workspace_flow_records_swept_*` in `tests/workspace_flow_records_test.php`.

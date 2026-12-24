---
name: flows-a-year-hunt
description: Bug hunt of automation flows after a year in use (2026-12-23): starts that were lost, people and records gone, failures by the hundred, what is kept; what was fixed, read clean, left
---

## What was fixed?
- Starts were lost without a word: the 61st event in an hour (`WS_SCHEDULED_CHAIN_HOURLY`, `ws_events_start()`), a start the flow refused (open runs, starts an hour, a table or channel its owner no longer reads), a right to the event's records taken away. The owner now gets "A flow of yours did not start" (`ws_flow_start_missed()`): inbox kind `flow_finished` with `action_id` 0, the same sentence once a day, none where the start box says never.
- Those starts stay lost, but for joins, which wait (`workspace-flows-starts-wait.md`).
- An approval box with "Any one of them" failed every run once one of its people was deleted; now the others are asked, as with a disabled account (`ws_step_approvers_gone()`).
- "Open a task without waiting" whose people are all gone opened a task for nobody and read as a success. The run's sentence now says nobody is on it.
- `ws_scheduled_queue` was never cleared, so what a start carried (a guest's message, a mail's sender) outlived its run for good. Ended starts go after 30 days (`ws_flow_starts_sweep()`, `workspace_recurring_job.php`).
- The dashboard's Automation flows card looked for approvals and for "Now" among the newest 40 runs: an approval waiting on you read 0 after 40 newer runs.

## What read clean?
- A flow edited, renamed, paused or deleted while its runs wait: a run keeps its version, name and channel; a pause stops new runs only; a deletion cancels the open ones, their tasks and approval requests stay.
- An owner disabled or deleted, a person of a Task, Let people know or approval box disabled or deleted: the box fails with its reason, or goes on with who is left.
- Two runs on one table row (revision, three tries), one start carried out twice (start key), flows starting each other (depth 8).
- "Try again" runs the failed box alone; boxes before it that sent something do not run again.
- One bell line per failed run, folded in the bell, is decided (`workflow/decisions-made-workspace-4.md`).

## What was left?
- #19183 a monthly digest sends everything again, as its last run was swept; #19185 a Wait late by half an hour with 600 open tasks; #19186 "Not run yet" 30 days after a run.
- Needs a decision: #19187 a live flow whose form is gone; #19188 hundreds of failed runs, and one customer's run; #19189 an erased person's name in a run that waits.
- `ws_scheduled_runs` (a row for each start, no customer data but a newcomer's name) is not swept: a digest's window and a converted action's history read it.

## How was it walked?
- On a sandbox with aged rows and failing stand-ins. Not tried: a table's column or a contact group deleted under a live start (read in the code), a flow taken to another site (only the API's graph, no screen).

Tests: `tests/workspace_flows_year_hunt_test.php`, `tests/dashboard_v2_flows_test.php`.

Related: docs/memory/workspace/workspace-flows-overview.md, docs/memory/workspace/workspace-flows-anchors.md

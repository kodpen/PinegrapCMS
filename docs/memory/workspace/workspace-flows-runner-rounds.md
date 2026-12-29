---
name: workspace-flows-runner-rounds
description: What drives a flow run and how late it can be; the order of one call (#19185: own moments, ready boxes, hourly looks); rounds of 3 boxes a run (#3473); publish warning for loop size (#3515)
---

## What drives a run, and how late can it be?
- `ws_scheduled_run()` calls `ws_flow_advance()` from `ws_tick`, `job.php` and `workspace_recurring_job.php` (`automation-flows-gate.md`); a start by hand or by the API advances at once.
- A due Wait waits at most for the next job tick or open screen; a task box is looked at hourly too (`WS_FLOW_RECHECK`); events wake waiting boxes and end leaving runs (`ws_events_process()`).

## In what order does one call work? (#19185, `ws_flow_advance()`)
- First the waiting boxes whose own moment has come (a Wait, the next try, sending hours, an answer's time, a task past its timeout), for half of the time at most; then the ready boxes; then the hourly looks at open tasks and approvals (`ws_flow_look_hourly()`), which keep a fifth of the time.
- In each the flows take turns (`ws_flow_rows_in_turns()`): one flow's thousands of open tasks or ready boxes do not hold another flow back. The due boxes are read once, without results (`ws_flow_looks_due()`, `WS_FLOW_DUE_READ`).
- A job (budget of `WS_FLOW_BUDGET_JOB`) goes on while it has time; a screen's call also stops at 30 boxes and 20 hourly looks (`WS_FLOW_LOOKS_TICK`), as somebody waits for it.
- Two jobs that meet: every look and box is claimed by a conditional write.
- Before, a call looked at 20 boxes, oldest first: with 600 open tasks a Wait that had ended went on in the 31st job. Now the first; 5,000 looks take one job (4 seconds on a sandbox).

## How does one call share its boxes? (`ws_flow_advance_boxes()`)
- Batches of ready boxes, oldest first and the flows in turns; a round gives each run at most `WS_FLOW_BOXES_PER_RUN` (3), then the run goes in `$full` and later batches leave it out.
- When no run under its share has a box to start and some run had its share, a new round clears `$full` and the counts; a batch starting nothing with `$full` empty ends the call.
- A screen's call stops at `WS_FLOW_ADVANCE_MAX` (30) boxes, any call at the deadline (`WS_FLOW_BUDGET_TICK` 10 s, `WS_FLOW_BUDGET_JOB` 25 s).

## Why rounds?
- Before #3473 a run that had its share was never picked again in that call: a lone run advanced 3 boxes per tick or job (a 200-box run took over an hour on the minute job) while the budget went unused. Rounds keep the fairness (each run's share per round is unchanged, two runs alternate) and let a lone run walk on.

## What warns at publish? (#3515, completes #3368)
- `ws_flow_loop_size_warnings()` (`flow_loops.php`, called from `ws_flow_loop_problems()`): `ws_flow_loop_box_runs()` counts each box that runs once (not the start, not a pure value box) plus each body box × `WS_FLOW_LOOP_ITEMS_MAX` (50); over `WS_FLOW_MAX_BOX_RUNS` (200) every loop with boxes gets a `loop_size` problem with warning true on its For each box. A body box behind a condition counts as if it ran.
- A warning, not a refusal: most lists are far shorter than 50 and the flow works for them; refusing would forbid a 4-box body outright. Before it, the run failed on the 200th box, after the work of the items before it was done.
- `ws_flow_loop_effects_warnings()` (#23222): when the loops' own boxes that open tasks or approvals or send can pass `WS_FLOW_LOOP_EFFECTS_MAX` (20) in one run, each such loop gets a `loop_effects` warning. Before it a list of 58 lifts opened 20 tasks, 30 items failed and the run ended as done. The size count reads a Find records box's limit too.

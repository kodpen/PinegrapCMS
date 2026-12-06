---
name: workspace-flows-run-view
description: The run view of the flow canvas (workspace_flow.js, PR #1555): Run, the runs list, a run shown box by box, the values each box received, how it is read again, what a failed read shows
---

## How is a run started?
- Run (live, version > 0, edit or run access) asks, then starts once (`state.starting`). Filled where no Publish is (`workspace-flows-window-bar.md`). A flow that starts at a time shows Run now in its place, for its editors only, through the same `startRun()` (`workspace-flows-run-now.md`).
- Its `start_token` (not the CSRF `token`) is kept until answered: a start sent again gets the first run.

## How are the runs listed?
- "Flow runs" lists them (`ws_flow_runs_list`, 20 a page) while nothing is selected; pressed only while the list or a run shows (`runsShown()`).
- A failed load keeps its reason (`state.runs.error`): with nothing listed, the panel shows it and Try again.
- A counts pill lists the runs at one box (`node`, `state` of `ws_flow_runs_list`, `workspace-flows-counts-canvas.md`).

## How is a run shown?
- A run picked: its button disabled meanwhile, only the last pick shown (`openSeq`). Its version's graph read-only; draft, selection, view wait in `state.stash`, saves keep sending the draft (`draftOf()`).
- Run states `RUN_STATES`: running, waiting, done, failed, cancelled, left (`workspace-flows-leave.md`). Each box: `wsf-run-<state>` tone, mark and word (none = not reached), result, a waiting task's link (`?task=`, `K.openTask()`, then `ws_tick`). Taken arrows marked; outline in words.
- A value box (`KINDS[kind].pure`) writes no step: no badge, a neutral "Values" mark in words (`stepBadge()`), listed after the steps (`runOrder()`).
- Cancel (`can_cancel`) asks (`askCancel()`, way out Keep running). Close and "All runs" bring the flow back as it was. `?flow=&run=` opens a run (the inbox line, #3514), `&box=` with that box selected.
- An assistant box shows its job record under its result (`assistRecord()`, the run's `assist`, `workspace-flows-assist-record.md`); `applyRun()` redraws it when it changed.

## What did a box receive? (T4, PR #2650)
- `runReads()` under the box's result: per field, each thread into it (`dataThreads()` of the run's graph) with `runValue()`: `text`, `outcome`, `status` from the step's result, outcome, status, else `steps[].outputs`; a constants box's row; a derived box's value is named (`fl_run_value_derived`), never worked out in the browser; empty for a box skipped or not reached, "not given yet" while it runs. A `{{trigger.*}}` value is not in the run's answer: named, never guessed.
- Once the box ran, the field as filled (`runFilled()`); "Show the template" (`state.runTemplates`) the field as written. The outline's reads (`drawReads()`) add the value. Test `test_workspace_flows_canvas_run_lists_the_values_received`.

## How is it read again?
- `ws_flow_run_get` after 2 s, ×1.5 up to 30 s while nothing changes; stops when ended or hidden, looks at once when shown. `poll.busy` is a run id: a slow look at the run before froze the next. `due` sends `ws_tick`. Polite live region.

## What does a failed read show?
- `pollFailed()` sorts by `error.code`, which `api()` sets only on an error read from a JSON answer.
- No answer (network, a server error page): the next look waits twice as long, up to 60 s; the run bar says so, with Try again, until a look succeeds; screen readers hear it once.
- A JSON refusal (flow binned with its runs, channel no longer read, workspace off, session ended or token changed) is final: the bar shows the server's reason and that the run is no longer followed (the side panel says so in place of "Still going"), Cancel goes, and neither the tick nor a tab shown again looks (`schedulePoll()`).

## How is it tested?
- `tests/workspace_flows_canvas_test.php` runs `pollRun()`, `loadRuns()` and their drawing from the script under Node, with stand-ins for the page (skipped without Node). The browser harness (`workspace-flows-canvas-harness.md`) runs Run, the runs list and a run read again until it ends.

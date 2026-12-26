---
name: workspace-flows-run-values
description: What GET /workspace/flow-runs/{id} gives per box beyond its status (A5, #2284): threads_in as the walk reads them, outputs from the result's data, what a reader without edit does not get
---

## What does a run's box carry?
- `threads_in`: every arrow into the box, `{from, on, taken}`. `ws_api_flow_step_threads_in()` (pure, api_flows.php) reads `taken` as the walk does: the box it comes from is `done` and `ws_flow_edge_takes($on, $outcome)` (any outcome for `always`). A failed box takes no arrow, not even `always`.
- `outputs`: `ws_api_flow_step_outputs()` (pure) reads the result's `data`, which `ws_step_result_data()` wrote per declared output: int, string (cut to `WS_API_FLOW_RESULT_CHARS`) or null; anything else is left out. Answered as a JSON object, `{}` when empty.
- The run's states come from `ws_flow_step_states()` of the run's rows (a later pass of a box stands for it); `ws_api_flow_run_present()` passes them to each box. The listing has no `steps`, so neither field.

## What does a reader without edit not get?
- A change box's `record_id` and a start-a-flow box's `run_id`: their `outputs` are `{}`, the rule `ws_step_result_shown()` applies to their sentence. Other kinds' values (message id, task id, status code, counts) go to every reader of the run.

## And the titles an assistant box kept?
- Architect (2026-12-26): a title kept in a step's result is read again with the reader's access where it is printed, else kind and number ("Page #4"), without the question or the check's reason; the job's own words (`summary`, `answer`) go only to a reader who opens every record. `ws_assist_steps_as_read()` (assist_names.php) does it for the run's answer (API and run view) and for "Try" on a chosen run.
- It follows the values into the boxes that keep them whole: a For each box's `items`, an End box's `list`, a variable. A sentence a later box wrote with a title in it stays as it was written, a text like any message.
- What a box is handed inside the run is not read again: `ws_step_run_values()` gives the stored values, the right of the person the run is for.

- The one-line result of the run lists is read the same way (`ws_flow_runs_results($viewer, …)` through `ws_assist_runs_as_read()`), a page of runs in as many queries as one.
- Architect (2026-12-26): the run webhooks stay as stored: a manager sets one up, and its body is what running sites' receivers take in. The webhook reference says that the body carries the flow's own values.

## Who else reads them?
- The canvas's panel actions answer with the same presenter (actions.php), so the run view has the fields. It draws `outputs`: `runValue()` in `workspace_flow.js` reads `steps[].outputs` for a thread's value (`workspace-flows-run-view.md`); `threads_in` is not drawn.

## Where are the rest of A5's parts?
- The run's flag (state and one-line result) is `workspace-flows-run-flag.md` (#2903; the run's result, #2385). Retry and skip were already API routes (F5a, #2098).

## How is it tested?
- `tests/workspace_flow_run_values_test.php`.

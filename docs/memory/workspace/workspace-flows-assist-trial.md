---
name: workspace-flows-assist-trial
description: Try on the assistant box: a trial job (ws_assist_jobs.trial) on the first three records, nothing written or sent; its one guard, the trial proposal, the refusal on every apply path, the panel (AB19)
---

## Where is it?
- `includes/workspace/assist_trial.php` (prefix `ws_assist_trial_`), loaded after `assist_second.php`; panel `assets/js/workspace_flow_assist_trial.js` (`window.PGWsFlowAssistTrial`, in the `workspace_flow.min.js` bundle); tests `tests/workspace_flow_assist_trial_test.php`. Picture `workspace/flows-assist-drawing/panels/try.jpg`.

## What does Try do on an assistant box?
- The box's Try tab (owner editing the draft) draws the trial panel in place of the box try. Action `ws_flow_assist_trial` (flow_id, node_id, do): `look` (cost line, records the filters match; no assistant), `start` (after = the cursor), `read` (job_id, polled every 3 s while working).
- A list takes `WS_ASSIST_TRIAL_RECORDS` (3) records after the cursor (`ws_assist_trial_pick()`; past the end from the start again); "Next 3 records" starts a new trial after the last one. A one-record job runs once ("Try again").
- Records not changed since the box's last real look are skipped, as in a run. Estimate: what a record cost the box's last 5 real jobs, else 1,000 tokens a record, rounded up to 100.

## Why can a trial job not disturb the real box?
- Its row has `trial` 1, `flow_id` 0, `run_id`/`step_id` 0 and `node_id` `~<job id>` (`ws_assist_trial_node()`); config keeps `trial_flow`, `trial_node`, `trial_found`, `trial_from`, `trial_next`. So the box's cursor, last looks, "Not looked at" filter, queue and job-start check never find it. It posts no work card.
- So a trial reads no working notes of the box (their key is flow and node).

## How is nothing written?
- One guard: `case 'propose_change'` of `ws_assist_tool_run()`, past the gate, hands a trial job's proposal to `ws_assist_trial_propose()`: the limit and `ws_ai_propose_change()` run on `$state['trial_changes']`, so the answer stores nothing; `ws_assist_trial_keep()` writes the row with status `trial` (no card, request id kept). Every writing tool (write_translation, propose_page_text, propose_form, propose_record, mark_checks, propose_page) ends there.
- A `trial` row is never pending: the job does not wait, apply-at-once skips it, `ws_assist_counts()` counts it rejected.
- `ask_question` and `note_for_next_time` call `ws_assist_trial_held()` at their own case: the question is logged (`question` with `text`), nobody is asked, the item is not marked; a note is not kept.
- `ws_assist_trial_tool_kinds()` names every tool (read, end, propose, send); the test walks `ws_assist_tools()` and the cases of `ws_assist_tool_run()` and fails for a tool it does not name.

## Where is a trial proposal refused?
- `ws_change_apply_check()` asks `ws_assist_trial_refusal()` before the state check, so the panel's Apply, the API and MCP route (`ws_api_changes_apply()`) and Approve all (`ws_assist_decide_all()`) refuse it. Tested on each path.
- The drawer opens it by its request (`ws_assist_trial_entries()` in `ws_assist_diff_context()`), with no button to decide; its foot says "Trial · nothing is written".

## What does the panel show?
- Head "Trial · nothing is written" and the box; the cost line; "Records found" with the count and the places tried; a row a record (would propose N changes with "See the difference", would ask, would fail, up to date, skipped); "Arrow: <outcome>" with the message boxes after it (`ws_assist_trial_sends()`, counted, never sent); "Outside its permission in the trial: N", tokens, time; "Correct the instruction" (Job tab), "Next 3 records"; the job record folded with the pill "Trial".
- The arrow (`ws_assist_trial_leaves()`): failed, else changed when it proposed, question, partial when a limit stopped it, nothing.

Related: docs/memory/workspace/workspace-flows-assist-jobs.md, docs/memory/workspace/workspace-flows-trial.md

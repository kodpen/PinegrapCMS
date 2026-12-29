---
name: workspace-flows-assist-trial
description: Try on the assistant box: a trial job (ws_assist_jobs.trial) on the first three records, nothing written or sent; how it stays apart from the real box, Next 3, the cost line, the panel (AB19)
---

## Where is it?
- `includes/workspace/assist_trial.php` (prefix `ws_assist_trial_`), loaded after `assist_second.php`; panel `assets/js/workspace_flow_assist_trial.js` (`window.PGWsFlowAssistTrial`, in the `workspace_flow.min.js` bundle); tests `tests/workspace_flow_assist_trial_test.php`. Picture `workspace/flows-assist-drawing/panels/try.jpg`.

## What does Try do on an assistant box?
- The box's Try tab (owner editing the draft; in the phone's list view, the box's form) draws the trial panel in place of the box try. Action `ws_flow_assist_trial` (flow_id, node_id, do): `look` (cost line, records the filters match; no assistant), `start` (after = the cursor), `read` (job_id, polled every 3 s while working).
- A list takes `WS_ASSIST_TRIAL_RECORDS` (3) records after the cursor (`ws_assist_trial_pick()`; past the end from the start again); "Next 3 records" starts a new trial after the last one. A one-record job runs once ("Try again").
- Records not changed since the box's last real look are skipped, as in a run. Estimate: what a record cost the box's last 5 real jobs, else 1,000 tokens a record, rounded up to 100.

## Why can a trial job not disturb the real box?
- Its row has `trial` 1, `flow_id` 0, `run_id`/`step_id` 0 and `node_id` `~<job id>` (`ws_assist_trial_node()`); config keeps `trial_flow`, `trial_node`, `trial_found`, `trial_from`, `trial_next`. So the box's cursor, last looks, "Not looked at" filter, queue and job-start check never find it. It posts no work card.
- So a trial reads no working notes of the box (their key is flow and node).

## How is nothing written?
- The one guard, the trial proposal and the refusal on every apply path: `workspace-flows-assist-trial-guard.md`.

## What does the panel show?
- Head "Trial · nothing is written" and the box; the cost line.
- "Records found" with the count and the places tried; a row a record (would propose N changes with "See the difference", would ask, would fail, up to date, skipped; "Would make: Live page “X”" for what is held back); "Arrow: <outcome>" with the message boxes after it (`ws_assist_trial_sends()`, counted, never sent); "Outside its permission in the trial: N", tokens, time; "Correct the instruction" (Job tab), "Next 3 records"; the job record folded with the pill "Trial".
- A new record: `workspace-flows-assist-new-record-counts.md`.
- The arrow (`ws_assist_trial_leaves()`): failed, else changed when it proposed or would make something, question, partial when a limit stopped it, nothing.

## Why did a trial say "Nothing to do" for a job that makes something?
- Only proposals and questions counted (#22409). Now each held make is a log line `would` (thing, name, changed; `ws_assist_trial_would()`): it counts for the arrow and the boxes behind it, on its record's row in a list, else in a row of its own.
- A bulk change keeps its kind and ids there, so a record it reaches reads "It would propose 1 change.", not "Up to date" (#22566).
- The name is told to whoever is told the job's words (`ws_assist_told()`) and opens its records; the job record says the kind alone.
- A new tool that makes something needs its line in `ws_assist_trial_would()`: a test walks the `send` tools.

Related: docs/memory/workspace/workspace-flows-assist-jobs.md, docs/memory/workspace/workspace-flows-trial.md

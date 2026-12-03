---
name: workspace-flows-assist-box
description: The flow box "Complete with an assistant" (kind assist): its schema, ws_assist_jobs, ws_assist_items and assist_job_id on ws_ai_requests and ws_ai_changes (step 11.0.302)
---

## What is the box?
- "Complete with an assistant" (kind `assist`) is a flow box that hands an assistant (Pinegrap AI or a model assistant) a job: one record or a list of records to look at and complete, by proposals a person decides.
- The schema is in place; the box on the canvas, the job engine and its card come in the next steps.

## Which tables and columns hold it?
- `ws_assist_jobs`: one row for each run of a box. Its run, flow step (`step_id`, the `ws_flow_run_steps` row) and node, the work card (`channel_id`, `message_id`), the actor, the assistant, `mode` (`single` or `list`), `status`, `outcome`, the settings of this run (`config`, JSON), the log (`log`, JSON lines), `summary`, its counts, tokens, list cursor and times.
- Job states: `queued`, `running`, `waiting`, `done`, `stopped`, `failed`.
- `ws_assist_items`: one row for each record a job looks at or touches: its position, `record_type` and `record_id`, `status`, `content_hash`, the request, a note, a question and its answer, tokens and times. `idx_record` finds a record's last look by the same box.
- Item states: `queued`, `running`, `skipped`, `nothing`, `proposed`, `applied`, `rejected`, `question`, `failed`, `left`.
- `ws_ai_requests.assist_job_id` and `ws_ai_changes.assist_job_id` (INT UNSIGNED, 0 for no job, index `idx_assist_job`): an assistant's request and a change it proposes, tied to their job the way a task run is tied by `task_id`.
- Statuses are VARCHAR, not ENUM, as in the flow tables: a state added later never turns into '' on a server that has not run its step.

## Which step adds them?
- `upgrade_2026_11_0_ws_assist_jobs()`, label 11.0.302 of 2026.11.0. Every table and column is added only when missing; the two columns are skipped where their table is absent. Both tables are in `get_tables()` (`install/index.php`).

## Who reads them?
- Nothing yet. The job and item rows will be written by `includes/workspace/assist_jobs.php`; until that lands the tables stay empty and the columns 0.

Related: docs/memory/plans/flows-assist-box.md, docs/memory/plans/flows-assist-box-engine.md

---
name: workspace-flows-assist-job-read
description: GET /workspace/assist-jobs/{id}, an assistant box's job read (state, progress, log, questions, tokens); assist on a run step; job_id on WorkspaceChange and its list filter
---

## Where is it?
- `includes/workspace/api_assist_jobs.php` (`ws_assist_api_job_*`, `ws_assist_api_step_job()`, `ws_assist_api_run_jobs()`); tests `tests/workspace_assist_job_read_test.php`. Added for the API to catch up with the box (plan workspace-api-catch-up, step GF3).

## What does the read answer?
- Route `workspace.assist_jobs.get`, workspace:read, object `WorkspaceAssistJob`; also an MCP tool. Built on the run view's record (`ws_assist_record_data()`), so the log's sentences are the record's.
- Fields: ids (flow, run, node), `box` and `flow_name` from the job's config, `assistant` key and `assistant_name`, `mode`, `trial`, `status` (row), `state` (card's), `outcome` (null while open), `channel_id`, `card_message_id`.
- `progress` from `ws_assist_counts()` plus `total` items; `tokens` input, output, total (an open job's total is its requests' sum now) and `advisor`, in none of the three (`ai-advisor-tokens-of-a-job.md`); `questions` one per item that asked (choices, answer, `open` while the item is still `question`); `log` rows {at, kind, text, detail, tokens, advisor}; `log_empty` when no started line; `summary` and `error` by `workspace-flows-assist-told.md`.

## Who reaches a job?
- `ws_assist_api_job_access()`: a reader of its run (`ws_flow_run_for()` + `ws_api_flow_run_reachable()`; edit access sees errors), else a reader of its card's channel (Claude's application only where Claude may be asked), else 404 "Job".
- The job itself with its token (X-Pinegrap-Job): `ws_assist_api_scope()` lets `workspace.assist_jobs.get` through for its own id; any other job is a read of no kind, 403 `outside_permission`.

## How are its records named?
- By `ws_assist_api_items_as_read()` (`assist_names.php`, loaded by its callers), before the log and the questions are written: the title kept on the item only where the reader may open the record at that moment (`ws_refs_resolve()`; a comment with its page), else "A record"; a record that is gone reads the same.
- Architect (2026-12-25): the job's token reads as the person the job runs for (`actor_id`), with their access at the moment of the answer; a person reads by their own. Any other application needs the record's scope and its owner's access; where one is missing, kind and number stand alone (`workspace-app-record-names.md`).
- Architect (2026-12-25): the panel reads the title the same way at the moment it is drawn: the run view (`ws_assist_records_of_run()`), the work card (`ws_assist_cards_map()`), a trial (`ws_assist_trial_read()`) and "See the difference" (`ws_assist_lines_as_read()`). A new place that says a job's title asks it.
- Architect (2026-12-26): a record's words on a work card are read with the reader's access, as its title is: the question, its choices, the answer and the note, for the person the job runs for and the managers too. One function, `ws_assist_card_closed()`, for the card, the run view, a trial and the API.
- Values the job leaves in its step's result: `workspace-flows-run-values.md`.
- The records are read in sets, for all cards of a page and all passes of a run together: a job of 43 records asks as many queries as one of three (`tests/workspace_answers_record_names_test.php`).

## What else names the job?
- A run read's step of kind `assist` carries `assist` (`WorkspaceFlowRunAssistJob`: job_id, status, outcome), null for other boxes or a box that started no job. Named `WorkspaceFlow…` so the flows-alone object list picks it.
- `WorkspaceChange.job_id` (`ws_ai_changes.assist_job_id`, null for 0) and `GET /workspace/changes?job_id=` (an empty list without the jobs' tables); the reach rule of the list still holds.
- No event: the Flows events are step GF5.

Related: docs/memory/workspace/workspace-flows-assist-job-scope.md, docs/memory/workspace/workspace-flows-assist-record.md

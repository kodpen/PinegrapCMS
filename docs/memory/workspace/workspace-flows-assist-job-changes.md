---
name: workspace-flows-assist-job-changes
description: The write route of a "Complete with an assistant" job (workspace.assist_jobs.changes.propose): order of its checks, the gate for each change, the job's change limit, a trial, what is stored
---

## What is the job's write route?
- `workspace.assist_jobs.changes.propose`: POST /workspace/assist-jobs/{id}/changes, workspace:write, dry_run, 201 `WorkspaceAssistJobChanges` ({job_id, changes: [{id, type, action, record_id, status}]}). Body `changes` as the propose route takes them.
- Order: the token's job is `{id}`; kinds' read scopes (`ws_api_proposal_scopes()`); `ws_changes_input()` for the run's actor (422).
- Then the gate for every change (`ws_assist_api_write_answer()`: apply → applied, propose → proposed, else 403 and nothing kept); the job's change limit (`ws_assist_api_changes_left()`: the cap of `ws_assist_changes_cap()` less the job's changes, or a further request's waiting changes; every change sent counts, one for a record already changed too; 422 `limit_reached`, logs `stopped`), counted and kept under the job's `GET_LOCK` (`ws_assist_api_changes_lock_sql()`; 503 when held 10 s).
- Then `api_dry_run_stop()`; a trial job's changes are kept `stale` by `ws_assist_api_trial_keep()` and nothing else follows; otherwise stored under the job's open request (none: request 0) and card (`ws_changes_store()`), each with its item, a `proposed` line and `ws_assist_apply_at_once()`; the request's answer does not log them again (`ws_assist_answered(..., true)`).
- It does not settle the job: the assistant's request ends it (Claude's `answer`/`fail`: `workspace-flows-assist-claude.md`).

Related: docs/memory/workspace/workspace-flows-assist-job-scope.md

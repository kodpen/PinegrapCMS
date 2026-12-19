---
name: workspace-flows-assist-job-scope
description: A job of the "Complete with an assistant" box on the external API and the MCP server: the job token, how a call carrying it is narrowed, the job's write route, the refusals
---

## Where is it?
- `includes/workspace/api_assist_jobs.php` (prefix `ws_assist_api_`, `ws_assist_job_token_`), loaded by `includes/workspace/api.php`; tests `tests/workspace_assist_job_token_test.php`. The gate it calls: `workspace-flows-assist-jobs.md`.

## What is the job token?
- `ws_assist_job_token($job, $app_id)`: `pgj_<job id>_<hmac>`, HMAC-SHA256 of the job's id and the application's id with the site's `ENCRYPTION_KEY`. No secret, no token.
- Good while the job is `queued`, `running` or `waiting` (`ws_assist_job_token_open()`); it ends with the job (403 `job_ended`). Only the application it was made for can use it (403 `job_token_invalid`).
- Handed to an outside assistant with its job (Claude, an app agent, an MCP agent: the steps after AB21 call `ws_assist_job_token()`).

## How does a call carry it?
- REST: header `X-Pinegrap-Job`. MCP: the argument `job` on any tool (`pg_mcp_arguments()` takes it out like `dry_run` and sets the header); beside `tools_read`/`tools_write`'s name it is moved into the run tool's arguments (`pg_mcp_compact_target()`). It is in no tool's schema, so the tool list's size is unchanged; the hand-over tells the assistant to add it.
- A call without it runs as before.

## What does a call with it reach?
- `api_job_scope()` (api/bootstrap.php) runs after validation, before the handler, in `api_run()` and `pg_mcp_route_run()`; it calls `ws_assist_api_scope()`. Without the Workspace module a token is refused (403).
- A GET route is read as a record by `ws_assist_api_record()`: its id's start names the kind (products, orders, customers → contact, pages, files, offers, erp.invoices → invoice…), its path `{id}` the record (a submitted form: `submission_id`). Gate `read`; off answers 403 `outside_permission` "Outside its permission" and logs `refused`. A read by id writes the item and a `record_read` line.
- The job reads itself: `workspace.assist_jobs.get` for its own id passes (`workspace-flows-assist-job-read.md`).
- A GET route of no kind (webhooks, users, settings…, another job) and every other write route answer 403 `outside_permission`: a job writes only through its own route (a change of the job, its line, undo).

## What is the job's write route?
- `workspace.assist_jobs.changes.propose`: POST /workspace/assist-jobs/{id}/changes, workspace:write, dry_run, 201 `WorkspaceAssistJobChanges` ({job_id, changes: [{id, type, action, record_id, status}]}). Body `changes` as the propose route takes them.
- Order: the token's job is `{id}`; kinds' read scopes (`ws_api_proposal_scopes()`); `ws_changes_input()` for the run's actor (422).
- Then the gate for every change (`ws_assist_api_write_answer()`: apply → applied, propose → proposed, else 403 and nothing kept); the job's change limit (`ws_assist_api_changes_left()`: the cap of `ws_assist_changes_cap()` less the job's changes, or a further request's waiting changes; every change sent counts, one for a record already changed too; 422 `limit_reached`, logs `stopped`), counted and kept under the job's `GET_LOCK` (`ws_assist_api_changes_lock_sql()`; 503 when held 10 s).
- Then `api_dry_run_stop()`; a trial job's changes are kept `stale` by `ws_assist_api_trial_keep()` and nothing else follows; otherwise stored under the job's open request (none: request 0) and card (`ws_changes_store()`), each with its item, a `proposed` line and `ws_assist_apply_at_once()`; the request's answer does not log them again (`ws_assist_answered(..., true)`).
- It does not settle the job: the assistant's request ends it (Claude's `answer`/`fail`: `workspace-flows-assist-claude.md`).

## What does the gate act as?
- The run's actor (`ws_assist_gate()` reads `actor_id`), whatever the key's owner. The handler of a read still runs with the key owner's rights, so a list read is narrowed by both the kind's gate and the owner.

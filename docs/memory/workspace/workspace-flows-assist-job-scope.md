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
- A call without it runs as before, except Claude's: the number of the job's request (`request=<id>`) passes the same gate (`ws_assist_api_gate()` from `ws_api_claude_job_stop()`), so a kind the box has switched off stays closed either way. An application agent's call without the token is held the same way while its mark is on (`agent-asked-only.md`), and is not tied to its job while it is off.

## What does a call with it reach?
- `api_job_scope()` (api/bootstrap.php) runs after validation, before the handler, in `api_run()` and `pg_mcp_route_run()`; it calls `ws_assist_api_scope()`. Without the Workspace module a token is refused (403).
- A GET route is read as a record by `ws_assist_api_record()`: its id's start names the kind (products, orders, customers → contact, pages, files, offers, erp.invoices → invoice…), its path `{id}` the record (a submitted form: `submission_id`). Gate `read`; off answers 403 `outside_permission` "Outside its permission" and logs `refused`. A read by id writes the item and a `record_read` line.
- The job reads itself: `workspace.assist_jobs.get` for its own id passes (`workspace-flows-assist-job-read.md`).
- A GET route of no kind (webhooks, users, settings…, another job) and every other write route answer 403 `outside_permission`: a job writes only through its own route (a change of the job, its line, undo).

## What does the gate act as?
- The run's actor (`actor_id`), whatever the key's owner. Architect (2026-12-27): a read shows what both the actor and the application's owner may read, a list and by id alike, for every outside assistant: `ws_assist_api_as_person()` takes the scopes both hold and the rows of the one who sees fewer (`ws_api_asked_reader()`: staff read every row; two role 3 people are refused).
- Tasks are asked of both, as staff do not read every channel: `ws_viewer_with()`, `ws_can_see_task()`; only the job's own channel needs the actor alone. The list leaves the rest out in its query (`ws_api_tasks_both_sql()`), so no page shows a gap.
- Architect (2026-12-27): a change keeps the person's rights, the box's permission and the application's scopes, and the owner's right to write is not asked; but it names only a record the job may read. `ws_assist_api_targets_stop()` refuses any other before it is looked up, in the words of a read (a rehearsal and a chain's step too, a record that is not there alike); a new record's answer is its number and state.

Its write route: docs/memory/workspace/workspace-flows-assist-job-changes.md

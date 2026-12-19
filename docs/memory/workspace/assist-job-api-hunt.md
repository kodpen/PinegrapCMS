---
name: assist-job-api-hunt
description: Bug hunt of an assistant job on the external API and the MCP server (api_assist_jobs.php): two faults fixed, what read clean, what was left
---

## What was the area?
- Given by the coordinator on 2026-12-19: `includes/workspace/api_assist_jobs.php` (the job token, the scope of a call carrying it, GET /workspace/assist-jobs/{id}, the job's change route, Stop, question answer, Undo) as an outside assistant sees it. Callers read: `api/bootstrap.php`, `mcp/tools.php`, `assist_jobs.php`, `assist_answers.php`, `assist_claude.php`.

## What did it fix? (tests in `tests/workspace_assist_job_api_hunt_test.php`)
- On the MCP server's compact address the job's token sent as `job` beside `tools_read`/`tools_write`'s `name` and `arguments` was dropped: a read ran as the application's own, past the job's gate and without its `record_read` line, and the job's change route answered 403 "Send the token of this job…". `pg_mcp_compact_target()` now moves it into the run tool's arguments, unless they hold their own `job` or the route has a parameter of that name.
- Two change calls of one job at once each counted the job's changes before the other's were kept, so both passed the job's limit of changes. The count and the store of `ws_assist_api_changes_propose()` are made under the job's `GET_LOCK` (`ws_assist_api_changes_lock_sql()`); a lock held 10 s answers 503 "This job is busy with another call. Try again in a moment."

## What read clean?
- The token: `hash_equals()`, bound to job and application, refused for another application, another job's id, a deleted job, an ended job (`job_ended`), after the secret changes; never in a query string or a log (`api_request_log` keeps no headers, MCP arguments are not logged).
- Scope: every read passes `ws_assist_gate()` with the run's actor; a write route other than the job's own and a GET route of no kind answer 403 with a `refused` line; another job's GET is refused; a call without the token is untouched; MCP takes no batches, so the job of one call never reaches the next.
- Reads: a reader of neither the run nor the card's channel gets 404 "Job"; `error` only for flow editors; an unseen kind is "A record".
- Stop, question answer, Undo: the person's own team devices session only; a question of another job is "This question is no longer open." (422).

## What was left?
- A read by id is not narrowed by the box's narrowing (folder, forms): the gate checks `inside` for changes only, the same as the job's own `read_record` tool; a decision of the gate, not of this file.
- Other writers of a job's changes (Claude's answer, an MCP agent's store) count the limit without this lock.

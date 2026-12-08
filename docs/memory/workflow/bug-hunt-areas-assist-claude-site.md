---
name: bug-hunt-areas-assist-claude-site
description: Bug hunt of Claude's flow jobs and the assistant job site settings (2026-12-08): a trial's and the limit's faults in the job route, Claude's unfinished answer, what read clean
---

## Which area was it?
- Claude as the assistant of the flow box "Complete with an assistant" and the site's settings for assistant jobs: `includes/workspace/assist_claude.php` (the queued request, the brief, a job not finished in time), `api_assist_jobs.php` (the job token's routes, what they read and write) and `assist_site.php` (`ws_assist_site_normalize()`, the day's limits, "Do not touch"), with their tests. PR named in the PR list by its title "Bug hunt — Claude jobs and assistant site settings".

## What was fixed?
- A trial (Try on the box) with Claude or an app agent wrote its changes through POST /workspace/assist-jobs/{id}/changes as pending rows and tried to apply them (a "Not applied" line each): the route keeps a trial's changes `stale` (`ws_assist_api_trial_keep()`), as the trial guard does (`workspace/workspace-flows-assist-trial-guard.md`).
- The job route let a change for a record the job had already changed pass its limit and kept it as another row: resending it went past the box's "Most changes" and the site's "changes a day". Every change sent now counts against `ws_assist_api_changes_left()`, the same number the brief gives (`workspace/workspace-flows-assist-job-scope.md`).
- Claude's watchdog logged `stopped` for a job when a further request (an answer on the card, a reply) timed out, so the job ended "Left unfinished"; that request now fails alone, as the hourly look already left it (`workspace/workspace-flows-assist-claude-end.md`).

## What was read and found clean?
- The token: made per job and application, checked with `hash_equals`, closed with the job; another job's read refused; every route but the job's write route and GET routes of a record kind refused; a read by id gated, logged and made an item.
- `ws_assist_api_job_access()` and the job read; the brief's kinds and changes filtered by the box's areas and "Content sent to outside assistants"; a list's record checked against it; claim and answer refuse a job no longer running.
- `ws_assist_site_normalize()` and `ws_assist_site_input()`: types, ranges, choices, area keys, "Do not touch" once each; the Pinegrap AI share; Stop all.

## What is left?
- A list read with the job token (id 0) still answers every record the key's owner reads, the "Do not touch" ones included: the documented behaviour (`workspace-flows-assist-job-scope.md`, "What does the gate act as?").
- The brief route answers for a request already closed while its job runs; claim refuses it, so no work follows. Not changed.

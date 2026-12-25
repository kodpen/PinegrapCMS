---
name: assistant-job-leave-kept
description: Where the leave of an assistant's job is kept (the request's work file, its keys), who writes it, how a change applied under it is marked and undone
module: assistant_panel
---

## Where is it kept?
- In the work file of the job's first request, `data/assistant_talk/request-<id>.json` (`ws_talk_work_file_change()` under one lock, the work list kept): `leave` {choice job|no, by, at, back_at}, `job` [request ids], and on each request `more`, `continues` (its first), `continued_by`, `settling`, `refused` (`assistant-job-goes-on.md`). No table or column.
- Only the card's buttons write `leave`, and only "Go on" (`ws_talk_job_continue()`) writes the job's ties. A missing or unreadable file, or one naming another person's or talk's request, is no leave.

## How is an applied change marked and undone?
- `ws_change_apply($person, $id, 'assist')`: `applied_by_kind = 'assist'` with `assist_job_id` 0. Undo is `ws_agent_change_undo()` for 7 days, on the change's card.
- The job card and "Undo this run" select by `assist_job_id` and never see it; `can_undo` and the undo need no job; the decision reads "Applied at once under the leave given for this job; …" where a flow job's names the work card.

Related: assistant-job-leave.md, assistant-job-goes-on.md

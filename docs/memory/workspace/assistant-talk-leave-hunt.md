---
name: assistant-talk-leave-hunt
description: Bug hunt of a talk's leave for one job (2026-12-19): leave taken back mid-run, card choice and "Go on" decided under the work file's lock; what read clean
---

## What was fixed?
- "Take it back" did not stop a run already going: `ws_talk_leave_apply()` read the leave once and applied every waiting change. With `$first_id` (passed by "For this job" and by a later request's run) it reads the leave again before each change: the one being applied finishes, the next waits.
- "For this job" and "No" pressed at once in two holders of the talk: both passed the check made before the lock, the last write won. The choice is now written inside `ws_talk_work_file_change()` only while no leave is kept; the second press answers "A choice was made for this job already."
- "Go on" ties (`ws_talk_job_continue()`): two "Go on" at once on one answer both tied; a job at its most (`WS_TALK_JOB_MOST`) dropped the new id from `job` but still wrote `continues`, so the leave reached a request its job did not list. Now each step under its file's lock: the taken-up answer is claimed only while `continued_by` is 0, the job lists it through `ws_talk_job_add()` (null at its most), and `continues` is written last.
- `ws_talk_job_first_of()` follows `continues` only when the first request's `job` lists the request (`ws_talk_job_holds()`).
- An answer of a "Go on" request stored before the tie was never applied under the leave; `ws_talk_job_continue()` runs `ws_talk_job_leave_run()` for a request already answered (the same run `ws_talk_job_answered()` uses).

## What read clean?
- Who may press: `pg_assistant_talk_leave` behind `ws_talk_find($viewer, …)` with the panel token; `ws_talk_leave_request()` refuses a request of another talk or asker; a decision only on the job's first request.
- Kinds: every `ws_change_types()` kind classed; a kind not listed, a bulk change (no `bulk` in any kind's actions) and an MCP call (no kind) ask; tier 3 asks.
- Applied under the leave: `ws_change_apply($viewer, $id, 'assist')` with every check of a person's approval and the atomic `pending` → `applying` claim, so two runs never apply one change twice.
- Work file path: `(int)` id only; a broken file reads as no leave.

## What was left?
- "This time" pressed twice applies the next change each time (as designed: one change a press).

Tests: `tests/workspace_assistant_talk_leave_hunt_test.php`. Related: assistant-job-leave.md

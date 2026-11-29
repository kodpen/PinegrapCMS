---
name: bug-hunt-areas-task-delegation
description: Hunt of the area task-delegation (bug-hunt-areas-13, 2026-11-29, PR #12500): includes/workspace/delegation.php and its API doors; what it fixed, what read clean
---

## What was the area?
- `task-delegation` of `bug-hunt-areas-13.md`: `includes/workspace/delegation.php` (hand-over, runs, stop and take back, the drawer's part, the context a run reads), with the API doors that call it (`ws_api_tasks_delegate()`, `ws_api_tasks_delegate_stop()` in api_resources.php, `ws_api_claude_task_present()` and Claude's task answer in api_claude.php).

## What did it fix? (PR #12500)
- POST /workspace/tasks/{id}/delegate/stop with `take_back` and `dry_run`: the rehearsal answered `stopped` for the person who asked for the run but may not change the task, while the real call answered 403. It now passes `take_back` to `ws_task_delegation_stop_check()` (`workspace-api-dry-run.md`).
- A run whose task's channel was switched off for its assistant, or shared outside the team, after the run began still got the task's title, description and notes in its request; Claude's answer was still written on the task. Now the block is empty and the answer 403 (`workspace/task-run-read-scope.md`).

## What read clean?
- One run per task (`ws_task_delegation_open_run()`); an application's proposal cannot land during a run (api_proposals.php answers 409), so the drawer's open row is never pushed out of its five.
- The agents' hourly brake counts the same `agent` value as a channel wake; the stop's rights (`ws_task_delegation_stop_problem()`); the drawer's `can_stop` agrees with it; earlier runs leave proposals out and render through the asker's rights.

## What was left?
- The bell of an app agent's task run (`task_assistant` in notify.php) is drawn with Claude's `bi-stars`; notify.php was held by an open PR: `bug` issue #12503.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-13.md, docs/memory/workspace/agent-tasks.md

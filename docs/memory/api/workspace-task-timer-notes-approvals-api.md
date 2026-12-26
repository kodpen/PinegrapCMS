---
name: workspace-task-timer-notes-approvals-api
description: GB6 API/MCP: task timer start and stop, a task note changed or deleted (own words), task_id on approvals, waiting_approval on a task, series on the update (ws_recurrence_moved)
---

## How does a client start and stop a task's timer?
- `POST /workspace/tasks/{id}/timer/start` and `/timer/stop` (`tasks:write`, dry run, MCP tools; handlers in `api_resources.php` beside the time routes). Both answer `WorkspaceTaskTimer`: `running` and `stopped`, each a `WorkspaceTaskTime` or null.
- Start runs `ws_task_time_start()`: the owner must pass `ws_task_time_may_log()` (on the task, its creator, or staff) else 403. A timer on another task is stopped and kept first and comes back as `stopped`; one already on this task keeps running. The dry run says `already` and `stops_task_id` (`ws_api_task_timer_start_finds()`, pure).
- Stop runs `ws_task_time_stop($viewer, task id)`: only a timer running on this task, as the drawer's Stop (`ws_task_time_stops_here()`). 409 `timer_not_running` with no running timer, 409 `timer_elsewhere` when it runs on another task.
- A stopped timer is announced as `workspace.task.time_logged` by `ws_task_time_close()`; no new event.

## How is a task note changed or deleted?
- `POST /workspace/tasks/{id}/notes/{note_id}` (also PATCH) changes the text; `DELETE` on the same address and its twin `POST …/delete` delete it. All `tasks:write`, dry run, `'mcp' => 'agent'`.
- The writer's alone (`ws_api_task_note_own_words()`): the person from their team devices session, an application's key only the notes it wrote (not its owner's, though the owner is staff). An OAuth connection gets 403: `ws_task_notes` keeps the sign-in application as the writer, one for every person and connection, so its own note cannot be told from another's. It proposes the change as a card instead (`workspace.changes.propose`, kind `task_note_edit`).
- The checks are shared with the panel's `ws_task_note_edit` / `ws_task_note_delete` actions: `ws_task_note_edit_check()` (own note written as oneself, else 403; empty or too long text 422 on text) and `ws_task_note_delete_check()` (writer, or staff roles 0-2, an application's note among them, else 403). A deleted note or one of another task is 404.
- Not announced as events (the panel announces neither). The answer is `WorkspaceTaskNote`; delete answers the note as it was.

## How does a client find a task's approval requests?
- `WorkspaceApproval.task_id`: the task a request is about (`record_type` task), null otherwise (`ws_api_approval_task_id()`, pure).
- `GET /workspace/channels/{id}/approvals?task_id=` lists only the requests about that task.
- `GET /workspace/tasks/{id}` carries `waiting_approval` (`WorkspaceTaskApproval?`: id, channel_id, message_id, title, closes_at): the newest open request about it whose deadline has not passed, asked for in the channel's running conversation (one from before a clear takes no answer; `state=open` of `GET /workspace/channels/{id}/approvals` leaves it out too, `all` lists it), in a channel the owner reads (Claude's key: only where Claude may be asked). Only on the single read, not on the lists.

## What happens when the update moves a repeating task?
- `POST /workspace/tasks/{id}` calls `ws_recurrence_moved()` after `ws_task_update()`, as a move on the board does. Body `series`: `this` (default) keeps the copy standing for its day of the rule; `following` moves the copies after it too when it is the newest copy of a running series.
- Before GB6 the API's date change left `recurrence_date` unkept, so the moved copy read the rule from its new day.

Related: docs/memory/workspace/workspace-api-task-time.md, docs/memory/workspace/workspace-task-timer-guards.md, docs/memory/api/workspace-task-files-cover-duplicate-api.md

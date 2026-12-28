---
name: workspace-task-checklist-api
description: GB2 (#14228) a task's own checklist item by item in the API and MCP (api_task_checklist.php): items on GET /workspace/tasks/{id}, POST …/check ticks, POST …/items adds
---

## What does a task answer about its checklist?
- `GET /workspace/tasks/{id}` (`WorkspaceTaskDetail`) carries `items[]` (`WorkspaceTaskChecklistItem`): `item` (index from 0 in the description), `text`, `checked`, `by` {id, name} and `at` of the last tick or clear (null when nobody touched it), `task_id` of the sub-task made of it, `follows` (true while that sub-task is not cancelled: the item is locked and takes no tick; false for a plain item and a cancelled sub-task's) and `subtask_status` (null without a sub-task).
- `follows` and `subtask_status` (#15487) let a team device client tell a locked item from an untied one without reading each sub-task, since a task's `children` gives ids only; a client that sees no `follows` key offers the tick and shows the site's refusal.
- A tick in `ws_task_checks` overrides how the line was written (`- [x]`); an item made a sub-task is checked while the sub-task is `done` and shows no `by`; while it is `cancelled` the item counts by its own tick, with `by`/`at`, and keeps `task_id` (#15341).
- `checklist_message_id`: the channel message whose list the task also carries, null when none or the owner cannot read its channel; its lines are ticked with `POST /workspace/messages/{id}/checks`, not here.
- The task list keeps only the counts `checklist_done` / `checklist_total`.

## Which writes are there?
- `POST /workspace/tasks/{id}/check` {item, checked}: the drawer's box. An item following an open or done sub-task is 422; one of a cancelled sub-task is accepted. `ws_task_check_set_check()` is shared by the panel's `ws_task_tick` and the dry run; the tick is stored under the owner's user id whatever the caller.
- A change announces `workspace.task.updated` with changed `ticks` (`ws_task_check_set()`); a call asking for what the item already is (`ws_api_task_checklist_tick_changes()`, the dry run's `changes`) writes nothing, keeps the item's `by`/`at` and announces nothing. Before, every call stored a new tick and announced.
- `POST /workspace/tasks/{id}/items` {text, 500 at most}: "Add an item" in the drawer. `ws_task_item_add_check()` builds the new description (after the last item, or at the end with an open code block closed) and runs `ws_task_update_check()`; the save is `ws_task_update()` with `ws_api_writer_app_id()`, so it announces `workspace.task.updated`.
- Items added to one task at the same moment (an assistant's parallel calls, two people) go in one after the other: `ws_task_item_add()` reads the task again under a lock of its own (#22922). Before, all were answered 201 and one in ten was gone.
- Both answer `WorkspaceTaskChecklist` (task_id, the two counts, items, checklist_message_id), scope `tasks:write`, dry run, MCP tools. A task the owner cannot change is 403, a refused item or text 422.

## Why are the handlers not named ws_api_task_check?
- `ws_api_task_check()` already exists in `api_resources.php` (the task write's people and leave check); the handlers are `ws_api_task_checklist_tick()` / `_add()`.

Related: docs/memory/workspace/workspace-subtasks.md, docs/memory/workspace/workspace-checklist-to-task.md

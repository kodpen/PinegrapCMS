---
name: workspace-api-task-bin
description: Tasks bin in the API, MCP, webhooks and assistants (PR #17275): DELETE and restore, deleted=1 on the list, two events, a delete proposed as a task change, asked every time
---

## Which routes?
- `includes/workspace/api_task_bin.php`, merged into `ws_api_routes()`: `DELETE /workspace/tasks/{id}` (`workspace.tasks.delete`), its IIS twin `POST /workspace/tasks/{id}/delete` (`_post`, `'mcp' => false`), `POST /workspace/tasks/{id}/restore` (`workspace.tasks.restore`). All `tasks:write`, all with a dry run after `ws_task_delete_check()` / `ws_task_restore_check()` (the panel's, `includes/fn/ws_task_bin.php`).
- The delete answers with the task as it was, the restore with the task; a task in the bin reads 404 everywhere but the restore. Refusals: 404 not in reach, 403 not its maker or channel manager, 503 before the upgrade.
- `GET /workspace/tasks?deleted=1` lists the bin (`ws_api_tasks_binned_list()`): the tasks the owner may restore, latest deleted first; only `channel_id` and `limit` are read, one page. It is named in the census test's allowed list, as it reads the bin on purpose.
- Every task carries `deleted_at` and `restore_until` (null for a live one; `ws_api_task_bin_moments()`).

## Which are MCP tools?
- The delete and the restore. Deleting for good is the person's own on the "Deleted tasks" screen: no route, no tool.

## What is announced?
- `workspace.task.deleted` and `workspace.task.restored` (`tasks:read`), from `ws_task_delete()` / `ws_task_restore()` themselves, so the panel's Delete and the API both announce: the task in the shape of the other task events plus `by`. `tests/webhook_channel_group_test.php` reads `ws_task_bin.php` beside `includes/workspace/` for them.

## How do the assistants delete a task?
- Never through the routes: a key of Claude's or Pinegrap AI's application (`ws_api_is_assistant()`) gets 403 on the delete.
- Both propose it as a change: kind `task` has the action `delete` in `ws_change_types()`. Pinegrap AI's `propose_change` and Claude's answer changes read the actions from there, so the two-way rule (`workflow/decisions-made-product-272.md`) holds with no `delete_task` tool of its own.
- A deletion is tier 3 (`ws_change_tier()`): the card asks every time, under a job's leave too. Applied, `ws_change_write_task()` calls `ws_task_delete()` and returns `binned`, so the audit reads it as moved to the bin; the check is `ws_task_delete_check()`.

Related: docs/memory/workspace/task-bin.md, docs/memory/workflow/decisions-made-workspace-88.md, docs/memory/workspace/assistant-job-leave.md

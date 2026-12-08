---
name: bug-hunt-areas-task-api-events
description: Bug hunt of a task's checklist, files, cover and Duplicate in the API/MCP and of workspace.task.updated / workspace.board.changed (2026-12-08): two faults fixed, what was read clean
---

## What was read?
- `includes/workspace/api_task_checklist.php`, `api_task_files.php`, `task_events.php` and their tests; `task_work.php` (tick, Add an item), `tasks.php` (Duplicate defaults, `ws_task_duplicate_cover()`), `fn/ws_task_files.php` (cover check and write), `api_resources.php` (`ws_api_tasks_create()`), `task_links.php` (`ws_task_links_set()`) read only.

## What was fixed?
- `POST /workspace/tasks/{id}/check` asking for what the item already is: every call stored a new tick row (new `by`/`at`) and announced `workspace.task.updated` with `ticks`, while its dry run said `changes: false`. It now writes only on a change (`ws_api_task_checklist_tick_changes()`). The route's details said "Not announced as an event", wrong since `ticks` joined the event; it now names the event.
- `POST /workspace/tasks/{id}/cover` with the cover already chosen: it moved the task's `updated_at` (synced apps fetched it again) and announced `cover`, while the dry run said no change. It now writes only on a change (`ws_api_task_cover_changes()`).

## What was read clean?
- The checklist items (tick over written state, sub-task items follow their task), Add an item's index and code-fence close, the item text's 500 cut.
- The files list (`ws_api_task_files()`), the cover check's 403/422 split, Duplicate's body (archived labels out, column only while to do, cover only while the copy tags it, blank title kept), `copy_of`/`copy_cover` not reachable from a body.
- `ws_task_changed_names()` (dates compared as `YYYY-MM-DD`, empty and null alike), `ws_task_updated_announce()` (nothing for an empty list), `ws_board_changed_announce()` parts and actions, the import hush.

## What was left?
- The panel's tick box (`ws_task_tick` → `ws_task_check_set()`) always toggles, so the same no-change announcement cannot be reached from the drawer; `task_work.php` was left as it is.

Related: docs/memory/api/workspace-task-checklist-api.md, docs/memory/api/workspace-task-files-cover-duplicate-api.md, docs/memory/workspace/workspace-task-board-events.md, docs/memory/workflow/bug-hunt.md

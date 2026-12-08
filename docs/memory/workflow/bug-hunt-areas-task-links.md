---
name: bug-hunt-areas-task-links
description: Hunt of Workspace task links (#14354, 2026-12-08): stale "Start anyway?" after a drawer link change, a half-written blocked_by over the limit, the self-link text; what was left
---

## What was the area?
- `includes/workspace/task_links.php` (a task waits for other tasks: `ws_task_links`), its script `assets/js/workspace_task_links.js` (the task drawer's Dependencies part, the lock on a row, "Start anyway?"), read only: the `ws_task_link_add` / `ws_task_link_remove` actions, `blocked_by` on POST/PATCH /workspace/tasks, the "can start" notice.
- The links are between tasks only; links from a task to pages, records or files are tokens in its text (`refs.php`), not this area.

## What was fixed?
- The drawer: after a link was added or taken off, the task kept its old `blocked_by`, so In progress from the status menu did not ask for a task just made to wait, and still asked "This task is waiting for #12…" after the last link was taken off. `changed()` now sets `task.blocked_by` from the new links with `PGWsTaskLinks.openBlockers()` (open ones, hidden ones too, as `ws_task_links_open_map()` gives them).
- PATCH /workspace/tasks/{id} with `blocked_by`: `ws_task_links_check()` counted only the ids sent, but `ws_task_links_set()` keeps the links to tasks the caller cannot see. A list that went over 20 with them took the other links off, then stopped at the limit and answered 422 with the links already changed. The check now counts the list after the replace (`ws_task_links_after_set()`, pure) and refuses before anything is written.
- The same check answered a task named in its own `blocked_by` with "#5 cannot wait for #5: the tasks would wait for each other"; it now says "A task cannot wait for itself.", as the drawer does.
- Tests: `tests/workspace_task_links_hunt_test.php` (the pure helper, the drawer's twin in Node).

## What was read and left?
- The loop check (`ws_task_link_cycle()`, `ws_task_link_map_from()`), the limit, add and remove rights, the drawer finder, the row lock, the notice: no fault.
- A cancelled task in front no longer blocks (only todo, doing, waiting do), but the people on the waiting task hear "can start" only when one is done (`ws_task_links_done()` from `tasks.php`). Whether a cancel should tell them is product behaviour, and `tasks.php` was held by an open PR: left.
- The drawer shows a cancelled task in front with the done mark and the "Cancelled" badge: drawn as not open by design.

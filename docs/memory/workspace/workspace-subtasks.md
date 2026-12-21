---
name: workspace-subtasks
description: Sub-tasks (BD8): "Make a task" on an item of a task's own checklist, ws_tasks.parent_task_id, the item following its sub-task, "Part of T-n", subtasks_completed, API parent/children
---

## What does it do?
- In the task drawer, an item of the task's own checklist offers "Make a task": a pill under a pointer, a "⋯" menu on touch (`workspace-task-page-under-chips.md`). It calls panel action `ws_task_item_task` (`task_id`, `item`), `ws_subtask_create()` in `includes/workspace/subtasks.php`.
- The item's words are read as `/task` reads them (`ws_checklist_item_task_fields()`). The new task stands in the parent's channel, `parent_task_id` = the parent, `description` = the item as written. No card is posted.
- One level only: an item of a sub-task makes none (refused). Who may change the parent may make one.

## How does an item know its sub-task?
- Column `ws_tasks.parent_task_id` (INT, 0 none, `idx_parent`), 2026.11.0 step 11.0.306, approved by the owner (2026-12-04).
- The item is found by its words, as for a message's item: `ws_subtask_items()` pairs the sub-tasks with the items through `ws_checklist_item_tasks_pair()`. Changing the item's words or the sub-task's description unties them; the sub-task stays. A sub-task's new words count its parent again (`ws_subtask_parent_to_count()` in `ws_task_update()`, #13476), so the parent's bar drops the item it no longer follows.

## How is a followed item drawn and counted?
- `ws_subtask_list_parts()` gives `ws_checklist_only_html()` the item's state (ticked while the sub-task's status is `done`, `locked`, title "Follows T-n") and the tag (`ws_subtask_tag_html()`: number, first person's face, due day while open, else the status). `ws_check_task_html()` draws `html` and the `pill` button for a task's own list.
- A followed item takes no tick: `ws_task_check_set()` refuses it (`ws_subtask_follows()`). `ws_task_progress_refresh()` counts it by `ws_subtask_ticks()`, so the "3/5" bar of cards, List view and My Tasks follows without a look change.
- `ws_task_set_status()` calls `ws_subtask_status_changed()`: the parent's count is worked out again.

## What happens to the item when its sub-task is cancelled?
- It is untied (`ws_subtask_follows()` false): not locked, counted by its own tick (or as written), ticked and cleared by hand in the drawer and with `POST …/check`. `ws_subtask_list_checks()` and `ws_subtask_ticks()` leave its own tick.
- The tag ("Cancelled", the T-n link) stays beside it, so readers see why it is still open.
- Reopened, the item follows again (locked, tick from the status, the hand tick kept underneath); set to Done, it is ticked. Pairing by words is unchanged.
- Before (#15341): the item stayed unticked and locked for good, the bar stuck at e.g. 3/4.
- Architect (2026-12-13): a cancelled sub-task unties its item; the tag and link stay; `workspace.task.subtasks_completed` is unchanged (it describes sub-tasks, not items).

## Where else does it show?
- The drawer of a sub-task: "Part of T-n" under the title (`detail.parent`, `partOf()` in `workspace_task_read.js`); the number opens the parent for a reader `ws_can_see_task()` lets through.
- My Tasks: "Part of T-n" on the row's second line (`ws_task_brief()` `parent`).
- Flows: `workspace.task.subtasks_completed` about the parent when the last open sub-task closes (done or cancelled), with `subtasks`, `subtask_id`, `actor_id`. Flows only, no webhook, like `workspace.task.overdue`.
- API: `parent` on every task; `children` on GET /workspace/tasks/{id}; `POST /workspace/tasks/{id}/item-task` (`workspace.tasks.item_task`, `tasks:write`, `dry_run`, 201).
- Not carried: channel templates and Duplicate copy no sub-tasks. Tasks are never deleted; a parent that is gone reads as no parent.

## Tests?
- `tests/workspace_subtasks_test.php`: pairing by words, ticks following, a cancelled sub-task untying its item, all closed, the tag and the followed item drawn.

Related: docs/memory/workspace/workspace-checklist-to-task.md, docs/memory/workspace/workspace-board-places.md

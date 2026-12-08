---
name: workspace-task-duplicate
description: "Duplicate" in a task's menu (BD9): opens New task filled from the task, nothing written until Create the task; what is copied, the ws_task_duplicate panel action, what BD3 and BD5 still wire
---

## What does "Duplicate" do?
- A row "Duplicate" (`bi-copy`) in `taskMenu()` (`assets/js/workspace.js`), so it shows wherever that menu opens: the channel's Board and List, My Tasks, the planning board, the calendar, the task page's menu.
- It asks the panel action `ws_task_duplicate` (read-only, `task_id`, `ws_can_see_task()`), then opens "New task" with the answer's `defaults`. Nothing is written until "Create the task" (`ws_task_save`).
- Over the API: `POST /workspace/tasks/{id}/duplicate` makes the copy at once from the same defaults (`api/workspace-task-files-cover-duplicate-api.md`).
- The form shows a note at its top: "A copy of T-128. Its dates, notes and time spent are not copied." (`task_copy_note`).

## What is copied?
- `ws_task_duplicate_defaults()` (`includes/workspace/tasks.php`, pure, tested in `tests/workspace_task_duplicate_test.php`): title, description, people, priority, department, channel ("Post the card in"), labels and column (`stage_id`, only with a channel).
- The description goes through `ws_recurrence_description()`: "- [x]" lines come back "- [ ]", and a checklist the task carried from a channel message is added as unticked lines, as a repeating task's copy.
- Never copied: start and due date, repeat, reminder, estimate, notes, time spent, links, approvals, sub-tasks, status (a copy starts "To do").
- The tags of the description come with their names (`description_labels`, from `ws_refs_resolve()` for the reader) and the tagged records (`refs`, `#` tags each once): the form draws chips, not raw `<#file:N>`, and "Tagged records" lists them. Before #13209 neither came, so the form showed "#<#file:7004>" and "No tagged records."
- The chosen cover comes as `cover_file_id` (-1 none kept; a picture only while the copy's description tags it, `ws_task_duplicate_cover()`); the form sends it with "Create the task" and `ws_task_save` stores it on the new task. Before #13209 a copy was back to the first picture.
- The form drops people it does not offer (somebody without the assign right), so none is sent hidden.

## What is still to wire?
- The action already returns `labels` (when `ws_task_labels_map()` exists, BD4) and `stage_id` (BD1's `ws_tasks.stage_id`). The New task form reads neither yet: BD3 (column in the drawer) and BD5 (labels in the drawer) make it read `defaults.stage_id` and `defaults.labels`.

Related: docs/memory/workspace/workspace-board-places.md, docs/memory/workspace/workspace-checklist-to-task.md

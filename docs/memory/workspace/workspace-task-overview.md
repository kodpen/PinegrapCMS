---
name: workspace-task-overview
description: The workspace-task-* files as a whole: which file answers which question about a Workspace task (read page, saves, labels, files and cover, duplicate, filters, timer, reminders, dates, /task)
---

## What does this cluster cover?
- One Workspace task as a record: how it is opened and saved, what it carries beside its fields (labels, files, cover) and the guards around its dates, timer and reminders.
- The channel's board columns are not here: `workspace-board-*` and the plan `plans/workspace-board-depth.md` (BD1 columns, BD4 labels, BD7 files and cover, BD9 duplicate).

## Which file answers what?
- Reading a task in the drawer: the drawing `workspace-task-read-drawing.md`, the page and New task's fields `workspace-task-read-page.md`, which answer draws after a save `workspace-task-read-saves.md` (#12491).
- Labels, team and channel, the tables, rights, API and `workspace.task.labels_changed`: `workspace-task-labels.md` (#13170).
- Files from the task's file tags, "Use as cover", `ws_tasks.cover_file_id`: `workspace-task-files-cover.md` (#13171).
- "Duplicate" in the task's menu, `ws_task_duplicate`: `workspace-task-duplicate.md` (#13174).
- My Tasks, planning board and Work Calendar filters: `workspace-task-filters.md`.
- Timer guards, one running timer per person: `workspace-task-timer-guards.md` (#11413).
- Reminders, overdue and meeting notices: `workspace-task-reminders.md`.
- A start or due date of 0000-00-00: `workspace-task-zero-dates.md`.
- The /task (/görev) composer command: `workspace-task-command.md`.

## Where is the code?
- `includes/workspace/tasks.php` (brief, list, save, duplicate), `labels.php` and `api_labels.php`, `includes/fn/ws_task_files.php`, `reminders.php`; screens in `assets/js/workspace.js` and `workspace_task_read.js`.

## When is a file added here?
- A new task feature gets its own `workspace-task-<topic>.md` and one line in "Which file answers what?" above.

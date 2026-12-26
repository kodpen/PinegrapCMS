---
name: workspace-task-overview
description: The workspace-task-* files as a whole: which file answers which question about a Workspace task (read page, saves, labels, files and cover, duplicate, filters, timer, reminders, dates, /task)
---

## What does this cluster cover?
- One Workspace task as a record: how it is opened and saved, what it carries beside its fields (labels, files, cover) and the guards around its dates, timer and reminders.
- The channel's board columns are not here: `workspace-board-*`, start `workspace-board-overview.md` (columns, labels, files and cover, sub-tasks, Duplicate, own fields).

## Which file answers what?
- Reading a task in the drawer: the page and how a value saves `workspace-task-read-page.md`, which answer draws after a save `workspace-task-read-saves.md` (#12491).
- The page's parts: the top, its value chips, "Add to the task" and quick dates `workspace-task-page-top.md`; the description, parts, Files tiles, notes and the foot `workspace-task-page-under-chips.md`; New task `workspace-task-new-form.md`; the task menu as a phone sheet `workspace-task-menu-sheet.md`.
- The drawings (both removed, in git): `workspace-task-read-drawing.md` (TM3), `workspace-task-look-drawing.md` (chips and "Add", 2026-12-12).
- Who may change its channel, and the line the channel left gets: `workspace-task-channel-change.md`.
- Labels, team and channel, the tables, rights, API and `workspace.task.labels_changed`: `workspace-task-labels.md` (#13170).
- Files from the task's file tags, "Use as cover", `ws_tasks.cover_file_id`: `workspace-task-files-cover.md` (#13171).
- "Duplicate" in the task's menu, `ws_task_duplicate`: `workspace-task-duplicate.md` (#13174).
- The parts of a task's row, built once for My Tasks, a channel's List and a Board card: `workspace-task-row-parts.md`.
- My Tasks, planning board and Work Calendar filters: `workspace-task-filters.md`.
- Timer guards, one running timer per person: `workspace-task-timer-guards.md` (#11413). A timer left running: `task-timer-forgotten.md`.
- Reminders, overdue and meeting notices: `workspace-task-reminders.md`.
- A start or due date of 0000-00-00: `workspace-task-zero-dates.md`.
- The /task (/görev) composer command: `workspace-task-command.md`.

## Where is the code?
- `includes/workspace/tasks.php` (brief, list, save, duplicate), `labels.php` and `api_labels.php`, `includes/fn/ws_task_files.php`, `reminders.php`; screens in `assets/js/workspace.js` and `workspace_task_read.js`.

## When is a file added here?
- A new task feature gets its own `workspace-task-<topic>.md` and one line in "Which file answers what?" above.

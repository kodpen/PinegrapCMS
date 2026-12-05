---
name: workspace-board-depth-card
description: Plan workspace-board-depth: the richer task card (BD7 files and cover, BD8 sub-tasks from the task's own checklist, BD9 Duplicate, BD10 a channel's own task fields): what each adds and what it reuses
---

## What does BD7 add (files and cover)?
- Today a task carries files only as `<#file:ID>` tags in its description and notes (`ws_file_usage()`); nothing lists them.
- A fold row "Files" in the task drawer: the tagged files of the description and the notes, with the Workspace file card; "Add a file" uploads through the writing box's upload and tags it in the description. No file table.
- A cover on the board card: the picture chosen in "Files" ("Use as cover"), else the first picture, else the picture of a tagged product. Column `ws_tasks.cover_file_id` INT (0 by itself, -1 none), approved by the owner (2026-12-04).
- A switch of the board, "Show covers", kept per browser like the view. The old `.ws-cb-thumb` rules in `backend.src.css` are reworked, not added beside.
- List view and My Tasks show a paper clip with the count, no picture.

## What does BD8 add (sub-tasks)?
- A message's checklist item already becomes a task (`workspace/workspace-checklist-to-task.md`). The same button, "Make a task", comes to the items of a task's own checklist in the drawer.
- The item's words are read as `/task` reads them (person, day, hours). The new task is in the same channel, with the parent recorded: column `ws_tasks.parent_task_id` INT DEFAULT 0, `KEY idx_parent`, approved by the owner (2026-12-04).
- The item then shows the sub-task's tag (number, face, due chip, status) and is ticked while that task's status is `done`, worked out on every read, as a roadmap step follows its task (`workspace/workspace-personal-plan-roadmap.md`). Its own tick is not taken then.
- The parent's "3/5" bar counts items as today. A sub-task shows "Part of T-128" under its title in the drawer and as a second line in My Tasks.
- One level only: an item of a sub-task makes no sub-task. Deleting the parent leaves the sub-tasks, without a parent.
- Flows: the event `workspace.task.subtasks_completed` when the last open sub-task closes.

## What does BD9 add (Duplicate)?
- "Duplicate" in `taskMenu()`: opens "New task" filled with the title, description with its checklist unticked, people, priority, department, labels and column; no dates, notes, time or sub-tasks. Nothing is written until "Create the task".

## What does BD10 add (a channel's own fields)?
- Only on the owner's word (`workspace-board-depth-rules.md`).
- A channel defines up to 10 fields for its tasks from the simple column types of `ws_wtable_column_types()`: text, number, money, date, person, status, checkbox. Formula, lookup, rollup, list and links stay with workflow tables.
- Proposed: table `ws_channel_task_fields` shaped as `ws_wtable_columns` (`channel_id` for `table_id`), and `ws_tasks.fields` MEDIUMTEXT, a JSON object by field id as a row's `cells`. The cell validators and editors of the workflow tables are called, not copied.
- Shown as value rows after the drawer's own rows; two fields a channel may be marked "On the card"; a Flows condition on a field; `fields` in the API.
- Cut: the model and API first, the drawer and card second.

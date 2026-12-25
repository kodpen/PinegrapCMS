---
name: workspace-board-places
description: Every place a Workspace task shows (board, drawer, My Tasks, calendar, /task, Flows, API, templates) and what columns, labels, files, sub-tasks and own fields put there
---

## Why this list?
- Owner (2026-12-03): the board's parts meet the existing areas, not stand beside them. A change to a board part checks each place below.

## What does a column put where?
- Board: the columns, the work limit "7/5". List and My Tasks' row and card: the column's name as a quiet chip where it differs from the status's. Task drawer: the status control lists columns under their status. Channel task card: the name in the status pill.
- My Tasks' Board keeps five status columns, since it mixes channels. `/task` and an item made into a task: the first column. Planning Board and calendar: nothing.
- Flows: a start filter "comes to the column" and a box field. Board automations: the rule line under a column's head. API, MCP, webhooks: `stage`, the column routes, `workspace.task.column_changed`; the board read's column `stage` and card `stage_id`. Channel templates: the columns. Export: the column's name.

## What does a label put where?
- Board: chips, "Filter" › "Label", "By label". List: chips and "Filter". Drawer: the "Labels" row. Channel task card: chips.
- My Tasks: tone dots on the row, chips on the card, "Filter". Planning Board and calendar: tone dots, three at most. The customer's history: chips on a task's line.
- `/task`, an item of a message's checklist or of a task's made into a task: `#name`, an existing label only (`workspace-task-labels-places.md`). Flows: the condition "The task's label is" and the "Labels" field of the Task and "Open a task without waiting" boxes (`workspace-flows-task-labels.md`).
- Labels over the API, MCP, webhooks: `labels` (also on the board read's cards, its `label` filter), the label routes, `workspace.task.labels_changed`. Channel templates and export: the labels (`workspace-task-labels-templates.md`).

## What do files and the cover put where?
- Board: the cover ("Show covers") and the paper clip. List and My Tasks: the paper clip with the count. Drawer: the fold "Files". Channel task card: the cover when the channel shows covers. API: `files` and `cover` on the single task; `cover` and `files_count` on the board read's cards. Elsewhere: nothing.

## What does a sub-task put where?
- Drawer: the sub-task's tag on the checklist item, "Part of T-128" on the sub-task. Board and List: the "3/5" bar as before. My Tasks: the parent's number on the second line.
- Flows: `workspace.task.subtasks_completed`. API: `parent` and `children`; `parent` on the board read's cards. Channel templates: a task's checklist as before; sub-tasks are not carried.

## What does a channel's own field put where?
- Board, My Tasks' Board, list rows (My Tasks, the Board tab's List, the Tasks tab, a record's window) and the channel task card: a badge of every field marked "On the card" (`workspace-task-fields-badges.md`). Drawer: a value row a field and the "Task fields" window. "Duplicate": the values.
- Flows: a condition (`workspace-flows-condition-task-fields.md`). API, MCP, webhooks: `fields`, the field routes, `workspace.task.fields_changed`; `field_line` on a task and the board read's cards. Channel templates: the definitions. Export: "name: value".
- Timeline, Planning Board, calendar, `/task`: nothing.

## What does the share link show?
- The board's columns and cards read only: number, title, labels, due chip and steps bar; faces only with "show people"; never the description, notes, files, cover, priority, a field's value or tagged records (`workspace-board-share-link.md`).

Related: docs/memory/workspace/workspace-board-overview.md, docs/memory/workspace/workspace-board-design-rules.md, docs/memory/workspace/workspace-board-columns-places.md

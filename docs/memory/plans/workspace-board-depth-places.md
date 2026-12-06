---
name: workspace-board-depth-places
description: Plan workspace-board-depth: every place a task shows (board, drawer, My Tasks, calendar, /task, Flows, API, templates) and what columns, labels, files and sub-tasks put there
---

## Why this list?
- Owner (2026-12-03): the new parts must meet the existing areas, not stand beside them. A step's PR names each place of its column below and says what it shows there, or why nothing.

## What does each place get from columns? (BD2, BD3)
- Board tab, "Board": the columns themselves, the work limit count. "List": the column's name as a quiet chip.
- Task drawer: the status control picks a column. The channel's task card message: the column's name in the status pill.
- My Tasks: the name on the row and the card; its Board keeps five status columns, since it mixes channels.
- `/task` and an item made into a task: the first column. Planning Board and calendar: nothing.
- Flows: a start filter and a box field. Board automations: the rule line under a column's head.
- API, MCP, webhooks: `stage`, the column routes, `workspace.task.column_changed`. Channel templates: the columns. Channel export: the column's name on a task's line.

## What does each place get from labels? (BD4, BD5)
- Board tab: chips, "Filter", "By label". List view: chips and "Filter". Task drawer: the "Labels" row. Task card message: chips.
- My Tasks: tone dots on the row, chips on the card, "Filter". Planning Board and calendar: tone dots.
- `/task` and an item made into a task: `#name`. Flows: a condition and a box field.
- API, MCP, webhooks: `labels`, the label routes, `workspace.task.labels_changed`. Channel templates: the labels. Channel export: the names. The customer's history (`workspace/workspace-customer-history.md`): chips on a task's line.

## What does each place get from files and cover? (BD7)
- Board tab: the cover and the paper clip. List view and My Tasks: the paper clip with the count. Task drawer: "Files". Task card message: the cover when the channel shows covers.
- API: `files` and `cover` on the single task. Elsewhere: nothing.

## What does each place get from sub-tasks? (BD8)
- Task drawer: the tag on the item, "Part of T-128" on the sub-task. Board and List: the "3/5" bar as today.
- My Tasks: the parent's number on the second line. Flows: `workspace.task.subtasks_completed`. API: `parent` and `children`. Channel templates: a task's checklist as today; sub-tasks are not carried.

## What does each place get from a channel's own fields? (BD10a to BD10c)
- Board tab, "Board": the line of the fields marked "On the card". Task drawer: a value row a field, the "Task fields" window. "Duplicate": the values.
- Flows: a condition. API, MCP, webhooks: `fields`, the field routes, `workspace.task.fields_changed`. Channel templates: the definitions. Channel export: "name: value" on a task's line.
- List, Timeline, the task card message, My Tasks, Planning Board, calendar, `/task`: nothing; they mix channels or have no room.

## What is not touched?
- A workflow table's board (`workspace/workflow-table-board.md`): it shares the component, so the column menu may come to it later as a plan of its own.
- The team-device app lives outside this repository (`mobile-api-shelved.md`): old clients keep working because the status values stay; its use of the new fields arrives as its own issue.

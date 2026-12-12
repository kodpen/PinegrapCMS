---
name: workspace-task-menu-sheet
description: The task menu ("⋯", right click, long press) as a bottom sheet on a phone (TL3): status steps as tiles, the rows, "Copy the task number" and "Copy the link" side by side; desktop keeps the list
---

## Where does the task menu open as a sheet?
- `taskMenu()` in `workspace.js` marks its header `sheet`, its status steps `step` and the two copy rows `pair`. Under 576 px `ctxMenu()` draws such a menu with `menuSheet()`, a `drawer-bottom` sheet built like the writing box's "+" sheet. On the desktop it stays the same list.
- Every place goes through `ctxMenu()`, so all get the sheet: the open task's "⋯", a row's right click or long press, a channel Board card's "⋯", the planning board and the Work Calendar.

## What does the sheet hold?
- The number and title as its title; the first four status steps as 74 px tiles, the first in the success tone ("Put off by a week", a fifth step on a task to do, leads the rows); the other rows in their order; "Copy the task number" and "Copy the link" side by side, 46 px.
- The split is the pure `menuSheetParts()` (`tests/workspace_task_menu_sheet_test.php`). The cover and label rows are the Board card's (`workspace-board-card-menu.md`).
- The open task's own "⋯" leaves out "Open the task" (`opts.isOpen`) and carries "Task fields" for who manages the channel (`workspace-task-page-top.md`).

## What was left unchecked?
- A real touch long press on a phone (the sandbox raised `contextmenu`, the same path) and a task bar's menu on the people board (`workspace_board.php`; the seed had none) (#15208).

## Why?
- Owner (2026-12-12, `workflow/decisions-made-workspace-69.md`): on a phone the task menu was a small list whose first row opened the task already open; the menus on a phone are bottom sheets. Step TL3 (#15208).

Related: docs/memory/workspace/workspace-task-read-page.md, docs/memory/workspace/workspace-task-duplicate.md, docs/memory/workspace/workspace-board-card-menu.md

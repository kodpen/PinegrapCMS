---
name: workspace-task-window-look
description: Plan (owner 2026-12-12): the task window, New task, the task menu and a column's menu built again as drawn: value chips and "Add", parts only when filled, a foot, sheets on a phone; steps TL1-TL6
priority: 6
---

## What is asked?
- Owner (2026-12-12, `workflow/decisions-made-workspace-69.md`): an opened task is rows of equal weight, half of them empty, and its menus are small lists. It is built again as drawn, for a phone and the desktop drawer alike.

## What does it never do?
- Add a table, a column or an API route, or change what a save sends: a chip opens the picker its row opens today (`workspace/workspace-task-read-page.md`), a note, a status step, a label and a field value go the way they go today.
- Change the status control and its menu, the drawer's width (544 px), a workflow table's board, or what a reader who may not change the task is allowed.

## Where is it drawn?
- `workspace/workspace-task-look-drawing/task-look.html`, boards A to F, a numbered list under each (`workspace/workspace-task-look-drawing.md`). A step builds every line that names it and ticks the numbers in its PR's "Screen check". Where the sheet and these words differ the sheet wins.

## Which steps? (claim as `[plan:workspace-task-window-look] <step>`)
One after another: TL1 to TL4 share `assets/js/workspace_task_read.js` and its styles. Each is a screen step, opened at 390 px and in the drawer, light and dark.

- TL1 (M) The page's top: the channel link, the cover, label chips, the value chips, "Add" with "Add to the task", a task just made. Board B lines 1 to 5 and 10, C lines 1 and 2, D lines 1, 2 and 4. Starts once BE1 of `workspace-board-card-ease` has landed: "Change the cover" opens its cover box.
- TL2 (M) Under the chips: the description's heading and progress, a part drawn only when it holds something, "Files" as tiles, the notes, the foot. Board B lines 6 to 9, 11 and 12, D line 3.
- TL3 (S) Quick dates over the month; the task menu as a bottom sheet under 576 px (`taskMenu()` in `assets/js/workspace.js`, every place that opens it). Board C lines 3, 4 and 6; line 5 is BE1's.
- TL4 (M) New task: `PGWsTaskRead.newForm()`. Board E.
- TL5 (S) A column's menu in `assets/js/workspace_board_channel.js`. Board F. Takes its turn with the BE steps and after the fix of issue #15069: never while another PR on that file is open.
- TL6 (S) Close-out: `workspace/workspace-task-read-page.md` and the files it names say what was built; the drawing folder is removed (its last commit named in `workspace-task-look-drawing.md`); this plan is deleted.

## What does each step test?
- The pure parts: which chips a task gives and in which order, which tiles "Add to the task" lists, the foot's button for each status, the quick dates' days. The screen itself on a sandbox.

Related: docs/memory/workflow/decisions-made-workspace-69.md, docs/memory/workspace/workspace-task-look-drawing.md, docs/memory/workspace/workspace-task-read-page.md, docs/memory/plans/workspace-board-card-ease.md

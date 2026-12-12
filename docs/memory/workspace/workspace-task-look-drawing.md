---
name: workspace-task-look-drawing
description: The drawing (removed, built by TL1 to TL5) of the task window as chips and "Add", its phone sheets, the desktop drawer, New task and a column's menu; six boards A to F, which file holds each
---

## Where is the drawing?
- `workspace/workspace-task-look-drawing/` (removed once built; in git at `2bbd56adee`): `task-look.html` with `task-look-dark.jpg` and `task-look-light.jpg`. See it with `git show 2bbd56adee:docs/memory/workspace/workspace-task-look-drawing/task-look.html > /tmp/task-look.html`. It carries the style block and helpers of the board-depth sheet (`workspace-board-depth-drawing.md`).
- `?theme=dark`, `?f=B` (one board), `?lang=tr`, `?notes=0` (boards without their lists). The owner saw it dark, in Turkish, without the lists (agent channel message 1694).

## Where is each board built?
- What was built is in the files below; where they and the sheet differ the code decides. Sample tasks, names and dates are examples.
- A, the window as it was on a phone: no step.
- B and D, the page on a phone and in the desktop drawer: the top `workspace-task-page-top.md` (TL1), under the chips `workspace-task-page-under-chips.md` (TL2).
- C, a phone's sheets: "Add to the task" (TL1, `workspace-task-page-top.md`), quick dates (TL3, same file), the task menu (TL3, `workspace-task-menu-sheet.md`; its cover and label rows are BE1's).
- E, New task: `workspace-task-new-form.md` (TL4). F, a column's menu: `workspace-channel-board-columns.md` (TL5).

## What came from a Design example and what was new?
- From the Design examples: the drawer, the pill, the menu, the bottom sheet, the icon tile, the writing box, the month.
- New: the value chip (36 px, 32 in the drawer), the dashed "Add" chip, the tile grid of "Add to the task", the foot (a note box and one button), quick date chips, the status tiles of the task menu, the stepper of "Work limit", the tone dots as targets of their own. A new screen reuses these before drawing its own.

Related: docs/memory/workflow/decisions-made-workspace-69.md, docs/memory/workspace/workspace-task-read-drawing.md, docs/memory/workflow/architect-draws-new-part.md

---
name: workspace-task-look-drawing
description: The drawing of plan workspace-task-window-look (TL1 to TL5): six boards with numbered lists; the task window as chips and "Add", its sheets on a phone, the drawer, New task, a column's menu
---

## Where is the drawing?
- `workspace/workspace-task-look-drawing/`: `task-look.html` with `task-look-dark.jpg` and `task-look-light.jpg`. The sheet draws itself with a script; it carries the style block and helpers of the board-depth sheet (`workspace-board-depth-drawing.md`).
- `?theme=dark` gives the dark look, `?f=B` one board, `?lang=tr` Turkish labels, `?notes=0` the boards without their lists. The owner saw it dark, in Turkish, without the lists (agent channel message 1694); the steps write the English labels.

## How does a worker read it?
- Under each board stands a list: number, part, today, new, step. A red pin on the board names the line. A step builds every line that names it and ticks each number in its PR's "Screen check" (`workflow/architect-draws-new-part.md`).
- Sample tasks, names, dates and counts are examples.

## Which board belongs to which step?
- A, the window as built on a phone, with what is wrong: no step.
- B, the window on a phone: a task with its parts, further down, a task just made. TL1 (top) and TL2 (under the chips).
- C, a phone's sheets: "Add to the task" (TL1), quick dates (TL3), the task menu (TL3; its cover and label rows are BE1's).
- D, the same page in the desktop drawer, "Add" open as a box: TL1 and TL2.
- E, New task today, new, and on a phone: TL4.
- F, a column's menu today, new, and on the desktop: TL5.

## What comes from a Design example and what is new?
- From the Design examples: the drawer, the pill, the menu, the bottom sheet, the icon tile, the writing box, the month.
- New and small: the value chip (36 px, 32 in the drawer), the dashed "Add" chip, the tile grid of "Add to the task", the foot (a note box and one button), quick date chips, the four action tiles of the task menu, the stepper of "Work limit", the tone dots as targets of their own.

## What does the sheet settle that the words left open?
- The order of chips: people, due, priority, starts, estimate, repeat, remind, department, the channel's fields. Normal priority shows no chip; a task with no due date shows a dashed chip "Due date".
- "Add to the task" lists only what the task does not hold. A part's tile does what that part's own button does today.
- The link to the window "Task fields" moves to the task's "⋯", for who manages the channel.
- The foot's button: "Start work" on a task to do, "Mark done" on one in progress or waiting, none on a finished one.
- On a phone the task menu is a small list under the button today (seen on the development site, 2026-12-11); TL3 makes it a bottom sheet.
- New task on a phone is a sheet on the keyboard; the chips scroll sideways.

Related: docs/memory/plans/workspace-task-window-look.md, docs/memory/workflow/decisions-made-workspace-69.md, docs/memory/workspace/workspace-task-read-drawing.md, docs/memory/workflow/architect-draws-new-part.md

---
name: workspace-task-page-top
description: The task page's top (TL1): quick dates over the month, cover with "Change the cover", channel link, label chips, value chips in a set order, "Add" and its tiles, the part "Fields"
---

## What stands at the top of an opened task?
- `top()` in `workspace_task_read.js`: the cover across the top (150 px) with "Change the cover", which opens the Board card's cover box (`PGWsTaskCover.open()`, `workspace-task-files-cover.md`); the channel link; the label chips with a dashed round "+" (no line without a label); the title; the value chips.
- Under the chips, before the description, the part "Fields" when the channel has a field (`fieldsPart()`, TF1): each field's control in place (`workspace-task-fields-screens.md`).
- The cover shows the picture itself (the file marked `cover` in `task.files`), not the card's 320 px copy.

## Which chips, in which order?
- `chipKeys()`: people (faces, first names), due, priority, starts, estimate, repeat, remind, department, then "Add". Normal priority gives no chip; Urgent is rose, High amber. A channel field is never a chip: it stands in the part "Fields".
- Without a due date, who may change the task gets a dashed "Due date" in the due place. `dueTone()`: late rose, today and tomorrow amber, a finished task plain.
- A chip opens the picker its row opened before (`valuePickers()`), under the chip line from its left edge, and saves the same way. A refusal stands under the chips.
- The month of "Starts" and "Due" (`pickDate()`) has four quick chips over it, from the pure `quickDays()`: "Today", "Tomorrow", "Next week" (its Monday), "No date". A press saves and closes like a day; the field's day is marked; 32 px in the drawer, 38 under 576 px (TL3, #15208).

## What does "Add" list?
- `addTiles()`: only what the task does not hold (`tileHeld()`) and the page offers (`offers()`), in this order: Responsible people, Labels, Cover, File, Checklist, Start date, Reminder, Repeat, Estimate, Priority, Department, Tagged record, Dependency, Customer approval, Hand to an assistant, Time spent (TL2: its part is drawn only once time is logged, so the tile is the way in; for who may log time).
- A channel field has no tile; only a channel with no field gives who manages it the group "This channel’s fields" with the tile "New field" (`fieldCells().fresh`), which opens the add form in the box's place.
- A value's tile opens its picker in the box's place. File opens the file chooser and adds it as "Add a file"; Checklist an "Add an item" box (`ws_task_item_add`); Tagged record, Dependency, Customer approval and Hand to an assistant open their part below and focus its first field.
- A box 372 px wide under the chips in the drawer, tiles 44 px; a bottom sheet titled "Add to the task" on a phone, tiles 52 px.

## Where did "Fields" go?
- The link to the window "Task fields" is a row of the task's "⋯" (the `extra` of `taskMenu()`) and the quiet "Edit fields" at the right of the part "Fields", for who manages the channel; the menu itself: `workspace-task-menu-sheet.md`.

## What tests it?
- `tests/workspace_task_read_test.php`: `chipKeys()`, `dueTone()`, `addTiles()`, `fieldCells()`, `quickDays()`.

## Why?
- Owner (2026-12-12, `workflow/decisions-made-workspace-69.md`): eleven rows of equal weight, half of them empty, became chips for what a task holds and one "Add" for the rest. Step TL1 (#15162); quick dates TL3.
- Owner (2026-12-21, `workflow/decisions-made-workspace-89.md`): a channel's own fields left the chips and "Add" for the part "Fields" (plan `task-fields-in-place`, TF1).

Related: docs/memory/workspace/workspace-task-read-page.md, docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-task-look-drawing.md

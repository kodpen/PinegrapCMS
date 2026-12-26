---
name: workspace-task-new-form
description: New task in the task drawer (TL4, board E): title, a quiet description line, chips (people, Due date, the column it starts in, Add) over the hidden form; a sheet on the keyboard on a phone
---

## What does New task show?
- `PGWsTaskRead.newForm()` (TL4, board E): "New task" and the channel ("#name", a button opening "Post the card in") in the head; the title without a border ("Task title"); a quiet line "Add a description…" whose tool row shows once it holds the caret; the chips; "Cancel" and "Create the task". Ctrl+Enter creates.
- Chips (`newChipKeys()`): the people (dashed with nobody), "Due date" (dashed until a day), the column it starts in, each value set from "Add", then "Add". The column chip reads `defaults.column`, which a board column's `add` names (`channel_board.php`); else "To do". It is not a picker: the board moves the task after the save.
- "Add" (`newTiles()`) lists what the old "More" held and is not set: start, reminder, repeat, estimate, priority, department, "Post the card in", tagged records. The chips write the hidden form (`saveValue()` calls `ctx.fresh`); Repeat, Remind and the records show their form box with "Done". Nothing is saved before "Create the task", which sends `taskDrawer.values()` as before.
- On a phone it is a sheet on the keyboard (`--ws-tr-kb` from `visualViewport`, which any open task sets for its pickers), floating as every drawer does: the drawer's gap at the sides and between it and the keyboard or home bar, all four corners (`ui/panel-drawer-workspace-drawers.md`). The chips in one line that scrolls sideways, the foot's buttons 44 px.

## What was left unchecked?
- A real phone keyboard: `--ws-tr-kb` was seen only with an imitated visual viewport in Chromium (#21450); and the column chip's tone dot for a channel's own column (the sandbox had status columns only) (#15236).

## Why?
- Owner (2026-12-12, `workflow/decisions-made-workspace-69.md`): New task was five fields and a "More" fold; it is built again as drawn (step TL4, #15236), the same chips and "Add" an opened task has.

Related: docs/memory/workspace/workspace-task-read-page.md, docs/memory/workspace/workspace-task-look-drawing.md

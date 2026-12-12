---
name: workspace-board-ease-drawing
description: The drawing (removed, built by BE1 to BE3) of a card's "⋯" and menu, the cover box, a file dropped on a card, the first labels, phone; six boards with numbered lists
---

## Where is the drawing?
- `workspace/workspace-board-ease-drawing/` (removed once built; in git at `8d232ea79e`): `board-ease.html` with `board-ease-dark.jpg` and `board-ease-light.jpg`. The sheet draws itself with a script from sample tasks; it carries the style block and helpers of the board-depth sheet (`workspace-board-depth-drawing.md`).
- `?theme=dark` gives the dark look, `?f=B` one board (`?f=BCD` several), `?lang=tr` Turkish labels, `?notes=0` the boards without their lists. The owner saw it dark, in Turkish (agent channel message 1675); the steps write the English labels.

## How does a worker read it?
- Under each board stands a list: number, part, today, new, step. A red pin on the board names the line. A step builds every line that names it and ticks each number in its PR's "Screen check" (`workflow/architect-draws-new-part.md`).
- What was built is in `workspace-board-card-menu.md`, `workspace-board-file-drop.md` and `workspace-task-labels-starter.md`; where they and the sheet differ the code decides.
- Menu rows drawn gray ("Start work" to "Copy the link") are today's rows and stay as they are. Sample tasks, names and counts are examples.

## Which board belongs to which step?
- A, the card today and the five presses to a cover: no step.
- B, the card's "⋯" and the task menu with "Add a cover…" and "Labels…": BE1.
- C, the cover box, the file chooser for a task with no picture, the toast: BE1.
- D, a file dragged from the computer over a card, uploading, done with "Undo", a file that is not a picture: BE2.
- E, the label picker opened from the card (BE1), the first set of six labels and "Add all six" (BE3), "Make labels" beside "No label" under "By label" (BE3).
- F, phone width: the "⋯" always shown with a 40 px target, the two rows, the picker as a bottom sheet; no file drop.

## What does the sheet settle that the words left open?
- The "⋯" is 26 px at the right end of the card's first line, after the priority chip; the line always keeps its room, so nothing moves when it shows.
- "Add a cover…" on a task with no picture opens the file chooser at once; with pictures it opens a box of tiles, three a row, nine at most, with "Upload a picture" and "No cover".
- A dropped file that is not a picture is added to the task and leaves the cover alone.
- A starter chip makes the label in the channel and ticks it on the task; "Add all six" ticks none.
- BE1 does not change how the task menu is shown on a phone; the sheet draws it as a bottom sheet.

Related: docs/memory/workspace/workspace-board-card-menu.md, docs/memory/workflow/decisions-made-workspace-68.md, docs/memory/workspace/workspace-board-depth-drawing.md, docs/memory/workflow/architect-draws-new-part.md

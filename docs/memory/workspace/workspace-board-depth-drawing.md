---
name: workspace-board-depth-drawing
description: The drawing of plan workspace-board-depth (BD2 to BD8): one sheet of eight boards, a numbered list of changes under each; columns, card, labels, task drawer, Trello import, phone
---

## Where is the drawing?
- `workspace/workspace-board-depth-drawing/` (removed once built; in git at `592ad1f18a`): `board-depth.html` with `board-depth-dark.jpg` and `board-depth-light.jpg`. The sheet draws itself with a script from sample tasks.
- `?theme=dark` gives the dark look, `?f=B` one board (`?f=BCH` several), `?lang=tr` Turkish labels, `?notes=0` the boards without their lists. The owner saw it dark, in Turkish; the steps write the English labels.
- It carries its tokens in its own style block, not `ui/look-sheet/sheet.css`, because B to H draw the rounder parts the look does not hold yet (`workflow/decisions-made-workspace-54.md`). Board A keeps today's corners.

## How does a worker read it?
- Under each board stands a list: number, part, today, new, step. A red pin on the board names the line. A line whose "New" reads "Unchanged" is left as it is.
- A step builds every line that names it and ticks each number in its PR's "Screen check" (`workflow/architect-draws-new-part.md`).
- A line whose step reads "look plan" was built by the rounder look's RL6 (`workspace-board-rounder-look.md`): a BD step does not restyle an existing part, it draws its new parts (menu, form, chips, dashed button, sheet) rounder.
- The plan's words it was drawn from are gone; what was built is in the topic files `workspace-board-overview.md` lists, and where they and the sheet differ the code decides. Sample tasks, names and counts are examples.

## Which board belongs to which step?
- A, the Board tab as built: no step.
- B, own columns on the board: BD2 (heads, work limit, "Add a column", drop place), BD3 (a column's rule line).
- C, a column's menu, rename, add, delete: BD2.
- D, the card: BD5 (labels), BD7 (cover, files' count, "Show covers"), BD3 (column chip), BD8 (steps count sub-tasks).
- E, grouped "By label": BD5.
- F, the task drawer: BD3 (status control), BD5 ("Labels"), BD7 ("Files"), BD8 ("Make a task", "Part of").
- G, the import window: BD6.
- H, phone width of B, C and F: the same steps.
- BD9 adds one menu row and is not drawn. "Timeline" (BD11, BD14) has its own sheet: `workspace-board-depth-timeline-drawing.md`.

## What does the sheet settle that the words left open?
- "Add a column" is 150 px wide and 120 px high, not a column wide; opened, its form takes its place.
- Columns share the board's width while each keeps 220 px; past that the board scrolls sideways.
- Deleting a column asks, and names the column that takes its tasks.
- The "Add a column" form chooses the status in a pill select: "To do", "In progress", "Waiting", "Done".
- A label's pencil in the picker opens the form that makes a label, with "Archive".

## What did the owner answer?
- Four agent questions on 2026-12-04, the pictures in the first three, all answered that day (`workflow/decisions-made-workspace-55.md`): columns as drawn, "Done" open to several columns (message 289); the team's and a channel's labels together, card and drawer as drawn (290); the import as drawn, archived cards off (288); the schema approved, built now (291).
- After message 289 three lines of B and C changed: several "Done" columns, a "Done" column's menu, the form's status as a pill select of four. The picture in the channel still shows a Segmented control of three.

Related: docs/memory/workspace/workspace-board-overview.md, docs/memory/workspace/workspace-board-places.md, docs/memory/workflow/architect-draws-new-part.md, docs/memory/workspace/workspace-channel-board-drawing.md

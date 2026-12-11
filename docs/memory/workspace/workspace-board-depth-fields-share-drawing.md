---
name: workspace-board-depth-fields-share-drawing
description: The drawing of a channel's own task fields and the board's read-only share link (plan workspace-board-depth, steps BD10b, BD10c, BD12): one sheet of seven boards; what it settles
---

## Where is the drawing?
- `workspace/workspace-board-depth-drawing/` (removed once built; in git at `592ad1f18a`): `fields-share.html` with `fields-share-dark.jpg` and `fields-share-light.jpg`. The sheet draws itself with a script from sample tasks and six sample fields of the channel "winter-campaign".
- `?theme=dark` gives the dark look, `?f=B` one board (`?f=ABC` several), `?lang=tr` Turkish labels, `?notes=0` the boards without their lists.
- Owner (2026-12-06): "Çizildiği gibi", to boards A to C (agent channel poll 62, message 883) and to E and F (poll 63, message 884); he saw them dark, in Turkish (`workflow/decisions-made-workspace-62.md`).

## How does a worker read it?
- As the plan's first sheet (`workspace-board-depth-drawing.md`): under each board a list of number, part, today, new, step; a red pin names the line. A step builds every line that names it and ticks each number in its PR's "Screen check".
- What was built: `workspace-task-fields-screens.md`, `workspace-board-share-link.md`; where they and the sheet differ the code decides. Sample tasks, names, dates and counts are examples.
- The sheet draws the rounder parts (`workspace-rounder-overview.md`); no corner is written as a number.

## Which board belongs to which step?
- A, the task drawer with a value row a field, a value edited in its row, "None", the link "Fields": BD10b.
- B, the window "Task fields" in three states (the list, a row's menu with the delete question, "Add a field"): BD10b.
- C, the card's line of the fields marked "On the card", and the board's "⋯" menu button: BD10b.
- D, a Flows condition on a task field: BD10c.
- E, the "⋯" menu's "Share the board…", the dialog, the made link, the menu while a link is open: BD12.
- F, the page the link opens, with and without people's names, and the line of a link that is not valid: BD12.
- G, phone width of A, B and F: the same steps.

## What does the sheet settle that the words left open?
- The toolbar gets no button of its own for either part: one round "⋯" button after "New task" opens the board's menu with "Task fields" and "Share the board…". The step that lands first builds the button and the menu; the other adds its row.
- The share dialog is the share links' own (`share-links-item-menu.md`): "Ends after" with 1, 7 (pressed) and 30 days, "Create"; then the address once with "Copy", the line "Shown once. Anyone with this address can read this board until <date>." and "Done". New on it: the switch "Show people's names", off.
- One open link a board. While it is open the menu shows "Shared by link until <date>", the count of opens and "Stop sharing" in place of "Share the board…".
- The shared page's card shows the number, title, labels, due chip and the steps bar; never the priority, cover, field line, notes' or files' count, tagged records. Faces only with the switch on. Nothing on the page can be pressed or dragged.
- The fields' line on a card stands under the labels, name in quiet text and value in the card's ink, a status with its tone dot; an empty value is not drawn, a ticked checkbox is its name with a tick.
- The window is about 440 px wide; "On the card" is a column of switches with its head; the type's label stands under the field's name.

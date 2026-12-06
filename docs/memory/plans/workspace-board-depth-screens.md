---
name: workspace-board-depth-screens
description: Plan workspace-board-depth: the screens in words (column head and menu, card with labels and cover, the drawer's Labels and Files, the import window) and the boards to draw
---

## Where do the parts come from?
- From the Design examples screen (`design_examples.php`) and the Board tab as built (`workspace/workspace-channel-board-look.md`, `-drawing.md`); the drawer's rows from `workspace/workspace-task-read-drawing.md`. A part that screen lacks is drawn by the architect and put there, never made up by a worker.
- This file is what the drawing starts from. Where the drawing and these words differ, the drawing wins.

## Which boards does the drawing need?
- A, the board today, for the difference. B, a board with its own columns: heads, one over its work limit, "Add a column". C, a column's menu open and its rename in place. D, the card: labels, cover, column name, sub-task progress, at rest and lifted. E, "By label". F, the task drawer: the status control with columns under statuses, "Labels" with its picker, "Files", a checklist item with a sub-task. G, the import window's three states. H, phone width (390 px) of B, D and F. Each dark and light.
- "Timeline" is drawn apart: `workspace/workspace-board-depth-timeline-drawing.md`.

## How does a column's head look? (BD2)
- As today: the status's dot in the column's tone, the name, the count in a pill; with a work limit "7/5", amber when over. At the row's end a ghost "⋯" shown on hover and focus, always on touch, only for who may change the channel's settings.
- The menu: "Rename" (the name becomes a field; Enter saves, Esc gives up), "Colour" (the eight tones as dots), "Work limit" (a small number field, empty for none), "Move left", "Move right", "Delete the column" (asks, naming the column its tasks go to).
- "Add a column": a dashed button 150 px wide after the last column of "Waiting", before "Done". It asks the name and the status ("To do", "In progress", "Waiting", "Done") in one small form.
- At phone width the menu is a bottom sheet; the column picker lists the columns under their statuses.

## How does the card look? (BD5, BD7, BD8)
- Cover first when shown: 16:9, the card's corner, no text over it.
- Then today's first line; the title; the labels as tone chips (name inside, at most three and "+2").
- Last line as today: due chip, steps "3/5" with the bar, notes' count, the paper clip with the files' count, faces.
- Nothing else is added: a column's name is not on the card inside its own column; in My Tasks' Board it is a quiet chip before the labels.

## What changes in the task drawer? (BD3, BD5, BD7, BD8)
- The status control's menu: the five statuses as group labels, the channel's columns under them as rows; a status with one column shows that row alone. The pill reads the column's name in its status's tone.
- A value row "Labels" after "Task priority": chips, "None" when empty; its picker has a search, tick rows with the tone dot, the team's labels first, then "This channel", and "Make a label “name”".
- A fold row "Files" before "Tagged records": file cards, "Use as cover" in a card's menu, "Add a file".
- In the description's checklist an item shows "Make a task" on hover (always on touch); an item with a sub-task shows the task's tag in place of the button.

## How does the import window read? (BD6)
- A dialog in three states. "Choose the file": one drop place, one line on how the file is exported. "Check": the counts ("6 lists, 84 cards, 9 labels, 5 people"), a row a list with its status select, a row a member with a team member select, the switch "Bring archived cards as cancelled", warnings folded. "Importing": a progress bar and the count, then "Open the channel".
- Buttons: quiet "Cancel", filled "Import" only in "Check".

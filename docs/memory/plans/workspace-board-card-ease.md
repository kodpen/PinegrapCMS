---
name: workspace-board-card-ease
description: Plan (owner 2026-12-11): a Board card's cover and labels within reach of the card: a "⋯" and two menu rows, a cover box, a file dropped on a card, a first set of labels; steps BE1-BE4
priority: 6
---

## What is asked?
- Owner (2026-12-11, `workflow/decisions-made-workspace-68.md`): covers and labels are built, but a board whose tasks have neither looks unchanged and nothing on a card leads to them. They come within reach of the card. No board background.

## What does it never do?
- Add a table, a column or an API route: the cover is `ws_tasks.cover_file_id` chosen by `ws_task_cover`, a file is added as the drawer's "Add a file" adds it, labels are written by `ws_task_labels` and `ws_label_save`.
- Change what the task drawer offers, the card's parts as drawn in `workspace/workspace-board-depth-drawing.md`, "Show covers", or the rows the task menu has today.

## Where is it drawn?
- `workspace/workspace-board-ease-drawing/board-ease.html`, boards A to F, a numbered list under each (`workspace/workspace-board-ease-drawing.md`). A step builds every line that names it and ticks the numbers in its PR's "Screen check". Where the sheet and these words differ the sheet wins.

## Which steps? (claim as `[plan:workspace-board-card-ease] <step>`)
One after another: each waits for the one before it to land, as they share `assets/js/workspace_board_channel.js`. Each is a screen step.

- BE1 (M) The card's "⋯", the two rows, the cover box, the label picker from the card: boards B, C, E line 4, F lines 1 to 3. "Add a cover…" and "Labels…" are rows of `taskMenu()` in `assets/js/workspace.js`, so the List view, My Tasks and My Tasks' Board get them; the "⋯" is the Board card's (`cardNode()`), for a task the reader may change.
  - The picker is the drawer's (`PGWsTaskLabels`), opened as a floating box. Test: the pure parts (which row reads how, which pictures the box lists, the toast's words).

- BE2 (M) A file dropped on a card: board D. Only files dragged from the computer (`dataTransfer.types` holds "Files"); a card being moved keeps today's drop places. The upload goes through `ws_attach` as "Add a file" does, then `ws_task_cover` for a picture; "Undo" puts back the cover choice the task had. A workflow table's row cards and a phone take no drop.

- BE3 (S) The first labels: board E lines 1 to 3 and 5, F line 3. The set (Design, Content, Store, Customer, Idea, Problem with their tones) is offered only while the channel and the team have no label, to who may make a label; a chip is made with `ws_label_save` in the channel, named through `lang()` at that moment. The same line in the drawer's picker.

- BE4 (S) Close-out: `workspace/workspace-task-files-cover.md`, the labels' screens file and `workspace-board-overview.md` say what was built; the drawing folder is removed (the commit named in `workspace-board-ease-drawing.md`); this plan is deleted.

Related: docs/memory/workflow/decisions-made-workspace-68.md, docs/memory/workspace/workspace-board-ease-drawing.md, docs/memory/workspace/workspace-board-design-rules.md, docs/memory/workspace/workspace-board-places.md

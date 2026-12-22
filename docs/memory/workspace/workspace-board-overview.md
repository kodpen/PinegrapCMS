---
name: workspace-board-overview
description: The channel Board's deeper parts (BD1 to BD14, BE1 to BE3, BO1, BO2): columns, labels, files, cover, sub-tasks, a card's place, own fields, Timeline, share link, Trello import; which file holds what
---

## What is it?
- A channel's Board tab brought level with Trello (owner 2026-12-03) without a second card kind, board screen or task table: every part is a property of today's task and shows wherever a task shows. Built in 2026.11.0, steps BD1 to BD14 (#13173 to #14085).
- The Board tab itself (views, toolbar, look, automations): the cluster `workspace-channel-board-*`, start `workspace-channel-board-tab.md`.
- The rules a new board part keeps and what is never built: `workspace-board-design-rules.md`. Where each part shows: `workspace-board-places.md`. Against Trello: `workspace-board-trello-compare.md`.

## Which decisions bind it?
- The five task statuses are fixed, a column is free: a column belongs to one status, and figures and flows read the status (`workspace-board-columns.md`).
- Team-wide labels and a channel's own labels together (`workflow/decisions-made-workspace-55.md`).
- "Timeline" as drawn (`workflow/decisions-made-workspace-61.md`); a channel's own task fields and a read-only share link of the board in 2026.11.0 (`workflow/decisions-made-workspace-62.md`).

## Which file holds what?
- Own columns (BD1 to BD3): `workspace-board-columns.md` (the column of a task, `ws_channel_stages`, the rules, the event), `-columns-places.md`, `-columns-flows.md`, `-columns-api.md`; the board's column menu and "Add a column": `workspace-channel-board-columns.md`.
- Labels (BD4, BD5): `workspace-task-labels.md` (tables, limits, rights, API), `-labels-screens.md`, `-labels-actions.md`.
- Files and cover (BD7): `workspace-task-files-cover.md`. Sub-tasks (BD8): `workspace-subtasks.md`. "Duplicate" (BD9): `workspace-task-duplicate.md`.
- A channel's own task fields (BD10a to c): `workspace-task-fields.md`, `-fields-screens.md`, the Flows condition `workspace-flows-condition-task-fields.md`.
- "Timeline" (BD11 #13843, BD14 #13884): `workspace-channel-board-timeline.md`, `-timeline-moving.md`.
- The read-only share link (BD12 #14052): `workspace-board-share-link.md`.
- The Trello import (BD6): `workspace-board-import-trello.md` (the reader, the preview, what maps to what), `-import-write.md` (the New channel window's dialog, the write in batches).
- A card's cover and labels from the card (BE1 to BE3, #15126, #15180, #15203; owner 2026-12-11, `workflow/decisions-made-workspace-68.md`): the "⋯", "Add a cover…", "Labels…" and the cover box `workspace-board-card-menu.md`; a file dropped on a card `workspace-board-file-drop.md`; the first six labels and "Make labels" `workspace-task-labels-starter.md`. No board background.
- A card's place kept by hand (BO1 #17386, BO2 #17451): `workspace-board-card-place.md`.
- The look: `workspace-board-rounder-look.md` (the Board tab's rounder parts, the toolbar's two rows under 768 px).
- The drawings, each a sheet in `workspace-board-depth-drawing/` (removed once built; in git at `592ad1f18a`) with a numbered list under every board: `workspace-board-depth-drawing.md` (columns, card, labels, task drawer, import, phone), `-timeline-drawing.md`, `-fields-share-drawing.md`; the card's cover and labels `workspace-board-ease-drawing.md` (`workspace-board-ease-drawing/`, in git at `8d232ea79e`). Where a drawing and a topic file differ, the code as built is checked first.

## How is a new part added?
- As a property of `ws_tasks` or a table beside it, shown in every place `workspace-board-places.md` lists, with its API field, Flows part and channel template part; a new table or column is asked first (CLAUDE.md, Fixed rules 5).
- A screen part is drawn first on a sheet of the drawing folder; a step builds every line of the list that names it and ticks the numbers in its PR's "Screen check".

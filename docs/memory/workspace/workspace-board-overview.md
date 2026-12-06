---
name: workspace-board-overview
description: The channel Board's deeper parts as a whole (plan workspace-board-depth): own columns, the Trello import, the drawings of the card, Timeline, own task fields and the share link; which file holds what
---

## What is it?
- A channel's Board tab against Trello (owner 2026-12-03): every part is a property of today's task and shows wherever a task shows; no second card kind, board screen or task table.
- The Board tab itself (its views, toolbar, look, automations) is the cluster `workspace-channel-board-*`, start `workspace-channel-board-tab.md`.
- The plan while it runs: `plans/workspace-board-depth.md`; its close-out step keeps this file current.

## Which decisions bind it?
- The five task statuses are fixed, a column is free: a column belongs to one status, and figures and flows read the status (`workspace-board-columns.md`).
- Team-wide labels and a channel's own labels together (`workflow/decisions-made-workspace-55.md`).
- "Timeline" as drawn (`workflow/decisions-made-workspace-61.md`); a channel's own task fields and a read-only share link of the board in 2026.11.0 (`workflow/decisions-made-workspace-62.md`).
- The owner's word on this plan: no step without its drawing; the architect draws.

## Which file holds what?
- Own columns: `workspace-board-columns.md` (the column of a task, `ws_channel_stages`, the rules, the event), `-columns-places.md` (where a column shows outside the board), `-columns-flows.md` (Flows, the rule line, channel templates' card), `-columns-api.md` (API, MCP, templates).
- The Trello import: `workspace-board-import-trello.md` (the reader, the preview, what maps to what), `-import-write.md` (the New channel window's dialog, the write in batches).
- The look: `workspace-board-rounder-look.md` (the Board tab's rounder parts, the toolbar's two rows under 768 px).
- The drawings, each a sheet in `workspace-board-depth-drawing/` with a numbered list under every board: `workspace-board-depth-drawing.md` (columns, card, labels, task drawer, import, phone), `-timeline-drawing.md` ("Timeline"), `-fields-share-drawing.md` (own task fields, the share link).

## How is a new part added?
- As a property of `ws_tasks` or a table beside it, shown in every place the plan's places list names for it, with its API field, Flows part and channel template part.
- A screen part is drawn first on a sheet of the drawing folder; a step builds every line of the list that names it and ticks the numbers in its PR's "Screen check".

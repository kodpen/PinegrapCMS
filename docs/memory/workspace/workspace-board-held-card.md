---
name: workspace-board-held-card
description: While a Board card is held the page and the board's strip scroll near an edge (edgeSpeed(), workspace_board_channel.js), a column takes a drop along its whole height, the drop mark stays in sight
---

## What moves while a card is held?
- Near an edge the page scrolls up and down and the board's strip sideways: 72 px from the edge (a fifth of a narrow view), from 120 px a second to 1.6 times the view's length, at most 1,400; nothing in the middle, after the card is let go, or 500 ms after the last `dragover`.
- One code for a channel's Board, My Tasks' Board and a workflow table's: `edgeStart()`, `edgeStep()`, `edgeStop()` in `workspace_board_channel.js`. What scrolls is the pane around the board, else the page under the panel's fixed bar (`pageOf()`, `pageView()`).
- It reads the browser's own drag, so a finger's drag, begun by a long press, runs it too. A long press taken for a drag opens no menu over it (`onContext()` in `workspace.js` listens to `dragstart` and `touchcancel`); the menu stays on the card's "⋯".
- Chromium scrolls a held card's view by itself in the outermost pixels, at about 1,170 px a second (measured, 2026-12-27): `edgeMove()` counts that, or the two add up.
- My Tasks' phone strip snaps to a column; `.ws-cb-held` turns that off meanwhile, or each small step is pulled back.

## Where does a column take a drop?
- Along its whole height: every column is as tall as the tallest one (`.ws-cb-col` stretches), an empty one included. A drop into an empty column puts the card first, one under the last card last.
- The drop mark stands where the card will land. At the end of a column scrolled out of sight it moves down the column's empty part to where it is seen (`markInSight()`).

## What was not tried?
- A finger on a real phone: headless Chromium starts no drag by a long press.

Tests: `tests/workspace_board_edge_scroll_test.php`.

Related: docs/memory/workspace/workspace-board-card-place.md, docs/memory/workspace/workspace-my-tasks-board.md, docs/memory/workspace/workspace-board-card-menu.md

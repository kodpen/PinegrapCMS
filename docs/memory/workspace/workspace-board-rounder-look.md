---
name: workspace-board-rounder-look
description: A channel's Board tab in the rounder look (RL6, board R4): the .pg-round pane, column 20 / card 16 / label chip 14 corners as tokens, the quiet "add" pill, the toolbar's two rows under 768 px
---

## What did RL6 change?
- Board R4 of `workspace-rounder-look-drawing-2.md` (`workspace-rounder-overview.md`). Only corners and the order of the bar's rows; every label, action and right stays, and `workspace-board-depth-drawing.md` still draws the rest.
- `mount()` in `workspace_board_channel.js` puts `.pg-round` on the tab's pane (`ws-pane ws-pane-board`): the toolbar's buttons, search and selects are pills, the view switch is the Segmented control as before, icon buttons (a column's "+" and "⋯") are 30 px circles (`ui/look-rounder-tokens.md`). `mountSource()` (a Data table's board, My Tasks' board) takes no `.pg-round`.

## Which corners does the Board read?
- `.ws-pane-board .ws-cb-col` `--pg-radius-column` (20), the card's `--ws-cb-radius` and the drop place `--pg-radius-task-card` (16), `.ws-pane-board .ws-lb-chip` `--pg-radius-chip` (14), the grouping chips and counts `--pg-radius-round`.
- The board-depth parts read the same tokens with their drawn values: the column menu `--pg-radius-menu`, its phone sheet `--pg-radius-bottom-sheet` at the top, "Add a column" and its form `--pg-radius-column`. The `.ws-pane-board` rules also reach My Tasks' Board layout.
- The line "Add a task…" at a column's foot is a pill field across the column (`.ws-cb-line`, `workspace-board-column-add-line.md`).

## How is the toolbar laid out on a phone?
- Under 768 px `barRows()` moves the parts into `.ws-cb-bar-head` (the search, "New task") and `.ws-cb-bar-tools` (Segmented control, grouping chips or task status, "Only mine", "Filter", "Automations"), one line scrolling sideways with no scrollbar (`ui/phone-bars-one-row.md`). From 768 px they go back into the one wrapping bar.
- The parts are moved, not reordered with CSS `order`, so Tab follows what is drawn; a focused part keeps focus over the move. The "Filter" box floats on the body, so the scrolling row does not clip it.
- Under 576 px "Only mine", "Filter" and "Automations" show the icon (word kept for screen readers) as 40 px round buttons, a pill of that height while they carry a count.
- Pinned by `tests/workspace_rounder_board_test.php`.

Related: docs/memory/workspace/workspace-channel-board-tab.md, docs/memory/ui/look-rounder-tokens.md, docs/memory/ui/phone-bars-one-row.md

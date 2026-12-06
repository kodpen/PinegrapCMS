---
name: workspace-rounder-look-lists-drawing
description: Drawing in words of the rounder look on the Workspace's list screens: board L1 the phone bar every list shares, L2 the Data list, L3 a Data table, L4 My notes; what was seen on a sandbox on 2026-12-04
---

## What is it?
- The boards of steps RL8 to RL10 of the rounder look (`workspace-rounder-overview.md`), line by line. The owner's answer: agent channel message 365 (`workflow/decisions-made-workspace-56.md`).
- Seen on a sandbox at 390 and 1440 px (2026-12-04): "New table" floated over the panel's foot line, twice on an empty Data list (#13222); My notes cut its search hint and left two icon buttons unnamed (#13225); the two screens put "new" in two places.

## Board L1: the bar of a list screen under 576 px
1. One row, in this order: the "new" action, the search field, the view select (where the screen has views), "⋯".
2. The "new" action is a round filled icon button, 40 px, the plus sign, its name ("New table", "New note") as `title` and `aria-label`. From 576 px it is today's worded pill.
3. No button floats over the page on a Workspace list screen: `.ws-wt-fab` and its rule go.
4. The search field is a pill that takes the row's free width; its hint is "Search" at this width.
5. The view select is a pill showing the chosen view and its count ("All (3)").
6. Every other action of the bar goes into "⋯" with its icon and its word: "Import from file" and "Deleted tables" on Data; "My highlights", "Lock" and today's "More" items on My notes.
7. An empty list: the bar has no "new" button; the empty state's own button is the filled pill. One "new" on the screen at any time.
8. The row never wraps and never scrolls sideways at 375 px.

## Board L2: the Data list
1. Its bar is L1 under 576 px. From 576 px: "New table", "Import from file", the views as the Segmented control with pill corners, the search pill and the bin as a round icon button, 30 px.
2. A table's card on a phone (the list driver's stacked row): the tile and the name on the first line, the description under it cut at two lines; one muted line "2 rows · 8 columns · Mine"; the row's actions in a "⋯" at the first line's end. The labels "Name", "Rows", "Columns", "Where" and "Action" are not drawn at this width.
3. The list card's head on a phone keeps "Select all" and "Sort"; the column picker and "Details" show from 576 px.

## Board L3: a Data table
1. Under 576 px the page title "Data" is not drawn: the trail "Data › name" and the table's head say it.
2. The head on a phone: the tile, the name, the row count; "New row" as the round filled icon button of L1; "⋯". Table / Board and "Filter" on a second line as pills. From 576 px today's one line with pill corners.
3. The grid stands in the card with no second frame: the card's line is the grid's only border.
4. The "#" column is as wide as its handle and number need (no empty band before them) and stays in view; under 576 px the first text column does not stay in view.
5. The totals lines ("Sum", "Average", "Smallest", "Largest") start at one left edge, in the meta text style. A line with no figure in any column is not drawn.

## Board L4: My notes
1. Its bar is L1 under 576 px. From 576 px today's words stay: "New note", "My highlights", "Lock", the search pill, "⋯".
2. The list card and the note card: 16 px corners; a chosen note row carries the accent line and the raised fill, no square edge.
3. On a phone an open note takes the screen: the bar of L1 is not drawn above it; the note's own head (Back, title, state, "⋯") is the top line.
4. The note's toolbar is one row of round icon buttons, 40 px on a phone; what does not fit goes to its "⋯", never cut.

## What is not drawn here?
- The channel's Files tab and the remaining Workspace screens: boards T1 to T7 in `workspace-rounder-look-rest-drawing.md` and `-rest-drawing-2.md`.

Related: docs/memory/workspace/workspace-rounder-overview.md, docs/memory/workspace/workflow-tables-data-list.md, docs/memory/workspace/workflow-tables-screen-bar.md

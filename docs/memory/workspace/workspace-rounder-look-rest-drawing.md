---
name: workspace-rounder-look-rest-drawing
description: Drawing in words of the rounder look on a channel's Files, Summary and Decisions tabs and on Today (boards T1 to T3, step RL11); what was seen on a sandbox on 2026-12-06
---

## What is it?
- The boards of step RL11 of the rounder look (`workspace-rounder-overview.md`), line by line; the tool screens are in `workspace-rounder-look-rest-drawing-2.md`. Only corners, sizes and the order of controls in a row change (`workspace-rounder-look-drawing.md`).
- Seen on a sandbox at 390 and 1440 px (2026-12-06), today and with `.pg-round` put on the pane: a document's row at 390 px cut its name and its line to "admin · 03…" beside three buttons; with the scope the three became 40 px circles and left the name less room still. "Preview" and "Download" had 8 px corners, a picture tile 10.4 px, Today's buttons 11 px.

## Board T1: the channel's Files tab
1. The pane (`.ws-pane-files`) takes `.pg-round`. The two group cards "Pictures" and "Documents" keep their heads and counts.
2. A picture tile: corner `--pg-radius-card`; its name and line stay over the picture's foot. Under 576 px two tiles a row share the card's width.
3. A document's row from 576 px: the type tile (corner `--pg-radius-chip`), the name, the line "who · when"; at the row's end "Preview" and "Download" as pill buttons and "Show in the conversation" as a round icon button, 30 px.
4. A document's row under 576 px, two lines: the name on the first, cut with three dots; "who · when" whole on the second. At the row's end one round "⋯", 40 px (`ws_more_menu_html()`), with "Preview", "Download" and "Show in the conversation", each with its icon and its word. A press on the name still opens the preview.
5. The empty tab keeps its dashed card and its sentence; corner `--pg-radius-card`.
6. Nothing in a row is cut at 375 px but a file's name.

## Board T2: the channel's Summary and Decisions tabs
1. Both panes take `.pg-round`: "Edit the summary" becomes a pill.
2. The "Time spent" card's three figures ("This month", "Total", "Unbilled"): corner `--pg-radius-chip`; they stay two and one under 576 px as today.
3. The Decisions tab's cards and its empty card: corner `--pg-radius-card`. It had no decision on the sandbox: a row of controls that does not fit at 375 px keeps R0 line 7 (the rest in a "⋯").

## Board T3: Today
1. The view (`.ws-home`) takes `.pg-round`; its head's "Density" becomes a round icon button, 40 px under 576 px.
2. The greeting card's buttons (`.pg-dash-btn`: "New channel", "New private channel", "Talk with a guest") read `--pg-radius-round` inside the scope; the dashboard outside the Workspace keeps its corners.
3. Under 576 px the three buttons stand one under the other at the card's width, 44 px high, the filled one first: no row of two with a third left alone.
4. The cards keep their 18 px corner and their heads; a card's count pill ("1 open task") and its link stay.

## What is not drawn here?
- The channel's Messages and Board tabs (R1 to R4) and the channel's own notes tab, which follows My notes (L4).
- The Messages area's mail screen and the Workspace's settings screens: they are not Workspace views and follow the panel's look.

Related: docs/memory/workspace/workspace-rounder-overview.md, docs/memory/workspace/workspace-rounder-look-lists-drawing.md, docs/memory/ui/look-rounder-tokens.md

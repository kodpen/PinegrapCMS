---
name: workspace-board-depth-timeline-drawing
description: The drawing of the Board tab's "Timeline" view (plan workspace-board-depth, steps BD11 and BD14): one sheet of five boards with numbered lists; the measures it settles
---

## Where is the drawing?
- `workspace/workspace-board-depth-drawing/` (removed once built; in git at `592ad1f18a`): `timeline.html` with `timeline-dark.jpg` and `timeline-light.jpg` (English labels, the lists under the boards). The sheet draws itself with a script from sample tasks; today is Thursday 26 November on it.
- `?theme=dark` gives the dark look, `?f=B` one board (`?f=AB` several), `?lang=tr` Turkish labels without the lists, `?notes=0` the boards without their lists.
- Owner (2026-12-06): "Açılsın, çizildiği gibi" (`workflow/decisions-made-workspace-61.md`). He saw it dark, in Turkish, in the agent channel (message 738).

## How does a worker read it?
- As the plan's first sheet (`workspace-board-depth-drawing.md`): under each board a list of number, part, today, new, step; a red pin names the line. A step builds every line that names it and ticks each number in its PR's "Screen check".
- What was built: `workspace-channel-board-timeline.md`, `-timeline-moving.md`; where they and the sheet differ the code decides. Sample tasks, names, dates and counts are examples.
- The sheet draws the rounder parts (`workspace-rounder-overview.md`): pills, round icon buttons, the tokens of `ui/look-rounder-tokens.md`. No corner is written as a number.

## Which board belongs to which step?
- A, the view as it opens on "Month": BD11.
- B, ten states of a bar and of the view: BD11 builds "At rest", the lift and the card of "Pointed at", "Starts too early", "No date" open and the empty view; BD14 builds the grips and pointers, "Moving the bar", "Moving one end", "One date", "With the keyboard", "May not change".
- C, the scales "Week" and "Quarter": BD11.
- D, the sizes three times enlarged, with their measures: both steps read it; it has no list.
- E, phone width, the List view grouped by week: BD11. BD14 changes nothing under 576 px.

## What does the sheet settle that the words left open?
- The task pane is 280 px wide and stays while the grid scrolls sideways; "‹ Today ›" stands in its head, not in the toolbar, so the toolbar keeps one row in Turkish.
- The scale control takes the place the group chips have on "Board": a row for each column of the channel is the only grouping.
- A day is 30 px on "Month" and 75 px on "Week"; a week is 80 px on "Quarter". A bar under 8 px is drawn 8 px wide.
- A dependency's arrow leaves the bar's lower edge 12 px before its end, so it never crosses the title after a bar.
- A late task keeps its bar's tone; the words "2 days late" follow it in rose. Rose as a bar's tone means only "starts too early".
- Tasks without a date: a fold row "No date" under the grid, closed at first, 50 rows then "Show more".
- A bar pointed at shows a card after 400 ms; the card is the place of the "Starts before T-138 ends" line.
- Keys (BD14): Left and Right move the bar a day, Shift moves the due date, Alt the start date, Enter opens the drawer.

Related: docs/memory/workspace/workspace-board-depth-drawing.md, docs/memory/workspace/workspace-board-overview.md, docs/memory/workflow/decisions-made-workspace-61.md

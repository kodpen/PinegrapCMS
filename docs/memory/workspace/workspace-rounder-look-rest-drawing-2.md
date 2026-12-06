---
name: workspace-rounder-look-rest-drawing-2
description: Drawing in words of the rounder look on My tasks, the flows list, the Decision Timeline (boards T4, T5, step RL12) and on the Planning Board, the Work Calendar and My calendar (T6, T7, step RL13)
---

## What is it?
- The boards of steps RL12 and RL13 of the rounder look (`workspace-rounder-overview.md`); the channel's tabs and Today are in `workspace-rounder-look-rest-drawing.md`. Every bar here is board L1 of `workspace-rounder-look-lists-drawing.md` under 576 px, built with `ws_bar_new_html()`, `ws_more_menu_html()` and `.ws-bar-list` (`ui/look-rounder-tokens.md`).
- Seen on a sandbox at 390 and 1440 px (2026-12-06): on My tasks "Filter" lay over the search field; the Planning Board's bar broke into two lines; My calendar's "New plan" floated over the panel's foot line; the flows list showed "New flow" twice when empty. Buttons had 8 to 10 px corners, icon buttons 8 px.

## Board T4: My tasks
1. The bar's frame and the list card take `.pg-round`. From 576 px today's order with pill corners: "New task", the scope tabs, "Filter", the search pill, "List or board".
2. Under 576 px one row: "New task" as the round filled icon button, the search pill on the free width, "List or board" as the Segmented control of two icons, "⋯" with "Filter" and the scope choices. Nothing lies over the search field.
3. The quick-add field ("Add a task…") is a pill at the card's top; a task's row and the group heads stay.

## Board T5: the flows list and the Decision Timeline
1. Both take `.pg-round`. The flows list from 576 px: "New flow" and "Quick setup" as pills; under 576 px "New flow" as the round filled icon button and "Quick setup" in "⋯".
2. An empty flows list draws no "New flow" in the bar: the empty card's button is the filled pill. One "new" on the screen.
3. The Decision Timeline's bar under 576 px: the search pill on the free width, then "Filter" as a round icon button; its count line and its cards stay, corner `--pg-radius-card`.

## Board T6: the Planning Board
1. The bar takes `.pg-round`. From 576 px today's order with pill corners and round icon buttons.
2. Under 576 px one row: "Add to the plan" as the round filled icon button, then "‹", "Today", "›", then "⋯" with "New task", "Clashes" and "Filter", each with its icon and its word. A clash count shows as a badge on "⋯".
3. The grid's card keeps its 16 px corner; the legend under it stays one wrapping line of dots and words.

## Board T7: the Work Calendar and My calendar
1. Both bars take `.pg-round`: "‹", "This month" or "Today", "›" and the month's name; round icon buttons for "Show the month in figures beside the calendar" and "Filter"; the views of My calendar as the Segmented control with pill corners.
2. My calendar under 576 px: "New plan" is the round filled icon button at the bar's start (L1 line 2). `.ws-mycal-fab` and its rule go: no button floats over the page.
3. The month grid's card and the day's list under it keep their corners; today's cell keeps its accent frame.
4. Each bar stays one row at 375 px: the month's name is cut with three dots before a control is.

Related: docs/memory/workspace/workspace-rounder-overview.md, docs/memory/workspace/workspace-rounder-look-rest-drawing.md, docs/memory/workspace/workspace-rounder-look-lists-drawing.md

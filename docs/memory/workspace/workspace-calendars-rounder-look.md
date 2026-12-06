---
name: workspace-calendars-rounder-look
description: The rounder look on the Planning Board, the Work Calendar and My calendar (RL13, boards T6, T7): one bar row at 375 px, the board's "⋯", round Figures and Filter, no floating New plan
---

## What did RL13 change?
- Boards T6 and T7 of `workspace-rounder-look-rest-drawing-2.md` (plan `plans/workspace-rounder-look.md`). Only the look and the layout: every button still does what it did.
- The three bars' frames carry `.pg-round` (`ui/look-rounder-tokens.md`): pill buttons and Segmented controls, round icon buttons. The grid cards, the legend and today's frame keep their corners.

## How does the Planning Board's bar stand on a phone?
- One row: "Add to the plan" as the round filled icon button (`ws-bar-new sm:d-none`, the worded one `d-none sm:d-inline-flex`), "‹", "Today", "›", then "⋯" (`.ws-bar-board-more`, `sm:d-none`).
- "⋯" holds New task, Clashes and "Filter", each with its icon and word (`ctxMenu()`). The clash count is a `.ws-bar-count` badge on its corner and joins its name ("More, Clashes: 3").
- The real "Filter" slot is hidden under 576 px (`.ws-bar-board > .ws-bar-filter`); the menu's "Filter" clicks its opener, whose `getBoundingClientRect` gives the rect of "⋯" while "⋯" is shown, so the box opens under "⋯". `barFilter()` itself is unchanged.
- 1 week / 2 weeks, "Just me" and the agents toggle were already in the Filter box on a phone (`barFilter()`'s `phone` parts).

## What changed on the Work Calendar?
- "Figures" (`figures()` in `workspace_calendar_cells.js`) is a round `pg-icon-button`; its name is its title, "Show the month in figures beside the calendar" or "Hide …", also its `aria-label`. The key `cal_figures` is no longer read by the script.
- "Filter" (`.ws-bar-cal .ws-bar-filter-button`) is a round icon button at every width (30 px, 40 px under 576 px), a pill of the same height while it carries a count; its word stays for screen readers and its title is "Filter".

## What changed on My calendar?
- Under 576 px "New plan" is the round filled icon button at the bar's start (`ws-bar-new sm:d-none`, hidden like the worded one until the plan tables exist). `.ws-mycal-fab`, its rules and the footer room kept for it (`html:has(…) #footer`) are gone.

## How do the bars stay one row at 375 px?
- `.ws-bar-frame.pg-round .ws-bar .ws-cal-title` shrinks and ends with three dots: the month's or the range's name gives way before a control does. Pinned by `tests/workspace_calendars_round_test.php`.
- My calendar's views keep their width under 576 px (`flex: none`). Its round New plan, the steps and the views fill a 375 px phone: under a 400 px bar (`@container ws-bar`) the name leaves the row instead of showing a 4 px sliver; at 430 px it reads "Ara 2026".
- The board's "⋯" ends the row (`margin-inline-start: auto`). Seen on a sandbox (2026-12-06) at 1440, 430 and 375 px, light and dark: no page wider than the screen.

Related: docs/memory/workspace/workspace-rounder-look-rest-drawing-2.md, docs/memory/ui/look-rounder-tokens.md, docs/memory/workspace/plan-board-grid.md, docs/memory/workspace/workspace-my-calendar-phone.md

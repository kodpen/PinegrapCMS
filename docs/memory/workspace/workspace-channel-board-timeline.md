---
name: workspace-channel-board-timeline
description: The Board tab's "Timeline" view (BD11): rows by column, bars, diamonds, ws_task_links arrows, "starts too early", the scales, "No date", the phone list by week; moving a bar is in -moving
---

## Where is it drawn?
- `assets/js/workspace_board_timeline.js` (`window.PGWsTimeline`), bundled before `workspace_board_channel.js` in `workspace_board_channel.min.js`. The board's script calls `PGWsTimeline.draw()` from `draw()` when `prefs.view` is `timeline`.
- The drawing: `workspace-board-depth-timeline-drawing.md` (boards A, C, E and B). Moving a bar, an end or a diamond (BD14): `workspace-channel-board-timeline-moving.md`.
- Its classes are `ws-btl-*`: `ws-tl-*` already belongs to the conversation timeline rail (`workspace-channel-timeline-rail.md`).

## What does it read?
- `ws_channel_board` with `group_by=status`, whatever chip "Board" keeps: a row group for each column "By status" draws (the channel's own columns or the five statuses), with the toolbar's search, "Only mine", "Filter" and figure. Finished tasks older than 14 days are left out as on the board's "Done".
- A card carries `start_date` (`ws_channel_board_task_card()`); "By status" also puts `blocked_by` on each card, the ids of the tasks on the board it waits for (`ws_channel_board_with_links()`, one `ws_task_links_map()` read). The API's card shape is unchanged.

## How is it drawn?
- A day is 30 px on "Month", 75 px on "Week"; a week 80 px on "Quarter" (`SCALES`). A bar keeps 2 px free at both ends and is never under 8 px (`barBox()`). The title stands inside a bar of 150 px or wider (`.has-title`, the only bar with side padding, #14402), else after it.
- Rows in a group stand in the Board's order (`rows()`), moved by hand as [[workspace-channel-board-timeline-rows]] says; an undated one is left out. One date is a diamond in the column's tone.
- A bar's tone is its status's (todo gray, doing blue, waiting amber, done teal like the done dot); rose only when it starts on or before the due day of an open task it waits for (`tooEarly()`), with a triangle and rose arrow.
- A late open task keeps its tone, "n days late" after it in rose. The grid is a week before the earliest task (or two weeks before today) to two weeks after the latest, at most two years either side (`range()`).
- The scale is kept per browser in `ws-board-scale` ("Month" at first), the view in `ws-board-view` (`board`, `list`, `timeline`). The address still says `view=board` (`tabAddress()`).
- "‹" and "›" scroll one unit (7, 30 or 91 days), "Today" puts today's line at the grid's first third; the month name at the left edge stays in sight (`pinMonth()`). Dragging the empty grid scrolls.
- A bar pointed at lifts; after 400 ms a card under it (above it near the foot) shows title, days, column chip, faces and "Starts before T-n ends".
- A row's face does not shrink beside a long title (#13884).
- "No date": a fold row, closed at first, open at first in the empty view, then as its fold leaves it (`noDateShown()`); 50 rows, then "Show more".

## What happens at phone width?
- Under 768 px (the sheet's E notes; the toolbar's two rows break at the same width) no bars: the tasks by the week of their due date, the start without one; a late open task in the current week (`weeks()`). Weeks end by the language (`channel-list-week-end.md`). Weeks with no task are not drawn; "Last week", "This week", "Next week", else the dates (their year: `workspace-channel-board-today.md`).
- The scale control is hidden and the views not chosen show their icon alone, the word kept for screen readers (`.ws-cb-view-word`).

## What tests it?
- `tests/workspace_board_timeline_test.php`: the pure parts run in Node (widths, 8 px, rows, too early, weeks), `ws_channel_board_with_links()`, the toolbar's third view and the words.

Related: docs/memory/workspace/workspace-channel-board-timeline-moving.md, docs/memory/workspace/workspace-channel-board-tab.md, docs/memory/workspace/workspace-board-depth-timeline-drawing.md, docs/memory/workspace/workspace-api-task-links.md

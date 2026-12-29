---
name: workflow-table-calendar
description: Calendar view of a Data table (#15687): rows as chips on the day of a date column in the Work Calendar's month grid; a chip opens the row drawer, a day's "+" a new row
---

## Where is the calendar, and what draws it?
- `workspace_wtables.php?id=N&view=calendar&by=COL&month=YYYY-MM`. The view switch in the head shows Table, Board (while a status column has choices) and Calendar (while the table has a date column); it shows once there are two views.
- `by` not a date column → the first one (`ws_wtable_calendar_column_id()`); `month` not a real month → this month. More than one date column gives a "Date column" segment in the card header, beside the month's arrows, "This month" and the month's name.
- Server-drawn by `includes/workspace/wtable_calendar.php` with the Work Calendar's classes (`.ws-cal`, `.ws-cal-day`, `.ws-cal-task`), not by `workspace.js`, which the tables screen does not load. Its own rules are an inline style (`ws_wtable_calendar_style()`), as the grid's.

## Which rows are shown, and how?
- Every row (`ws_wtable_rows()`, the 5000-row limit), the query bar's filter and sort applied (`ws_wtable_query_rows()`); a day's chips stand by the hour, those without one first, or in the bar's sort when one is chosen ([[football-tournament-hunt]]; before, always in the table's order, so the three shown were not the day's first). Whole weeks from the language's first day (`ui/list-period-week.md`); days of the next or last month are drawn faded and hold their rows too.
- A chip: the first filled text cell, else "Row n"; a date with a time puts the clock first, in the site's time format. Three a day, then "N more", which shows the rest in the cell.
- Rows whose cell holds no date (or text that is no date) are counted under the grid: "Rows without a date: N". A row dated outside the grid is neither drawn nor counted.
- Phone (under 768 px): one column of the days that hold a row, and today, each named in full, as the Sends calendar. A month with neither (days of the next month are not drawn there) says "No row in this month."; before, the card was blank.

## How does it write?
- A writer's chip links to `…&row=M#ws-wt-row-form`: the row drawer, as a table row's click. A reader's chip is text.
- A day's "+" (shown on hover or focus, always on an empty day and on touch screens) opens the new-row drawer in place with the day put in the date field (a time column at 09:00); without the script, `&new=YYYY-MM-DD` fills it from the server (`ws_wtable_calendar_new_value()`).
- Saves are the row drawer's: nothing new in the store. `ws_wtable_grid_back_qs()` keeps `view=calendar`, `by` and `month` (no page), so a save comes back to the same month.
- The filter box keeps the view through hidden fields (`ws_wtable_screen_query_bar()`'s `$keep`); its tags and Clear keep it too.

## What pins it?
- `tests/workspace_wtable_calendar_test.php`; the filter box keeping the view: `tests/workspace_wtable_query_test.php`.

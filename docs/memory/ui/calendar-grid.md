---
name: calendar-grid
description: The server-drawn calendar grid (pg_calendar_grid_html()) of Communication › Sends › Calendar and a Data table's Calendar view: what it draws, what a screen hands in, how a further screen uses it
module: calendar_grid
---

## What draws a calendar on the server?
- `includes/fn/calendar_grid.php`, loaded by the screen's own module (`require_once`), not by `functions.php`. Callers: `pg_messages_calendar_grid_html()` (Sends, week and month), `ws_wtable_calendar_grid_html()` (a Data table's month) and `pg_calendar_month_html()` (the Calendars screen's month, `calendar-month-screen.md`).
- Before, each had a copy of the heads, the cells, the marks and "N more"; a change to one missed the other. The HTML is the same as before, and the look too.
- The Work Calendar and My calendar are drawn by their scripts, not by it; the site's calendar pages and widget keep their own.

## What is the grid's, and what is the screen's?
- The grid's: the days (`pg_calendar_grid_days()`: a month's whole weeks or one week, each day with `in_range`, `today`, `weekend`), the weekday heads read off the first seven days, the cell with its number, its full name for a phone, and the marks `ws-cal-out`, `ws-cal-today`, `ws-cal-weekend`, `is-empty` (nothing on it and not today).
- The screen's: queries, rights, chips and links. It hands in what stands on each day (date => list, any shape) and parts: `class`, `name`, `date_text` and `body`; `id`, `day`, `number` (a link in place of the plain number), `tools` (a day's "+") and `after` (a line under the days) only when it has them.
- `date_text` is the screen's because the two write a date differently: Sends `14/11/2026`, a Data table `14.11.2026`.
- The phone's one column is the screen's CSS under its own class (`.pg-sendcal` in `backend.src.css`, `ws_wtable_calendar_style()`), not the grid's.

## How does "N more" work?
- `pg_calendar_grid_chips_html($items, $shown, $chip, $more)`: past the limit `$chip` is called with `$extra` true. A Data table draws those chips hidden and its button shows them; Sends gives '' and links to the day's week.

## What does a further screen find?
- An event over several days stands under each of its dates in the list handed in: the grid draws whatever a day holds and joins nothing across days.
- Text a part returns is HTML: the screen escapes it. `date_text` is plain text, the grid escapes it.

Test: `tests/calendar_grid_test.php` (both screens against their old grids: months starting on every weekday, four to six weeks, three first days, no rows, more rows than fit).

Related: docs/memory/ui/list-period-week.md, docs/memory/ui/messages-area-sends-calendar.md, docs/memory/workspace/workflow-table-calendar.md

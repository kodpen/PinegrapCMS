---
name: calendar-month-screen
description: The Calendars screen's month on the shared grid: whole weeks, an event on each of its days, chips, "N more", Remove on a chip; what the site and the classic dashboard's table keep
module: calendar_month
---

## What draws the month of the Calendars screen?
- `pg_calendar_month_html()` (`includes/fn/calendar_month.php`, loaded by `get_calendar()` for the panel's screen only) on `pg_calendar_grid_html()` (`calendar-grid.md`). `get_calendar()` still reads the events, checks who may see each and draws the head with the arrows and filters.
- Whole weeks: the neighbour months' days are drawn faded, with their events and their own link that starts an event. Before, they were empty cells.
- Its look is under `.pg-calmonth` (`backend.src.css`); the box has the id `ws-calendars`, as the Workspace's measures (`--ws-*`) are given to ids that start with `ws-`.

## On which days does an event stand?
- On each of its days, in the month and in the week's list: `pg_calendar_occurrence_last_day()` and `pg_calendar_occurrences_by_day()`. One that ends at midnight takes no part of the day it ends on, as in the Workspace's layer. One that began before the first day drawn is there too.
- Before, it stood on its first day only.
- The clock is on the first day's chip only, and only with Show Start Time. The tooltip gives the state, the name and the whole date range (`calendar-grid-day-link.md`); the week's list writes the range under each day.

## What does a chip do?
- The name opens the event on that date. A repeating event's chip has a button that removes the date or brings it back, shown under the pointer, in keyboard focus and always on touch. Before, "Remove" was a text link in the cell.
- `pg_calendar_event_panel_rights()`: a user who may not publish events reads a published event as plain text, with no button. Who sees which event is unchanged (`validate_calendar_event_access()`).
- Past four chips the rest are behind "N more", a `<details>`: it opens in the cell, without a script, and the view stays the month.

## What is a day's "…" menu?
- "Close this day" (`commerce/calendar-close-a-day.md`), on a day where a date begins that this person can remove (`pg_calendar_day_close_offered()`); in the week's list in the day's head. In the month it shows under the pointer and in keyboard focus, on touch and on a phone always.

## What keeps the old table?
- The site's calendar pages (their HTML is the same) and the classic dashboard's small table (`$output_minimal_calendar`, `.monthly_calendar`). The rows handed back as an array: `calendar-phone-and-card.md`.

## What is it on a phone?
- One column below 768 px, chips with their words: `calendar-phone-and-card.md`.

Tests: `tests/calendar_month_test.php`, `tests/calendar_panel_view_test.php`, `tests/calendar_day_add_test.php`.

Related: docs/memory/ui/calendar-phone-and-card.md, docs/memory/ui/calendar-grid.md, docs/memory/ui/calendar-grid-day-link.md, docs/memory/ui/calendar-event-exception-endpoint.md

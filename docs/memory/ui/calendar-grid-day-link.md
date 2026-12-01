---
name: calendar-grid-day-link
description: The panel's calendar (calendars.php, get_calendar()): a day starts Create Event on that day, the unpublished star is named and explained under the grid, the filter row's widths
module: calendar
---

## What does a day of the panel's calendar do?
- Month view: the day number is a link to `add_calendar_event.php?date=YYYY-MM-DD`, plus `&calendar_id=<id>` when one calendar is viewed (the id `get_calendar()` verified against the user's calendars), as the "Create Calendar Event" button carries it. Week view: an icon button (`.pg-icon-button`, plus-circle) in each day card's head. Built by `pg_calendar_day_add_link()`; accessible name and title "Create an event on {date}", the date by `get_absolute_time()` long, in the site's order.
- Drawn only when `pg_calendar_day_add_allowed($user, $minimal)`: a panel user (role below 3, or `manage_calendars`) and not the dashboard's small calendar. A site calendar page (no user) never gets it.
- The form opens 09:00 to 10:00 that day (`calendar-event-shared-form.md`). Before (until step CE1), a day was no link and a new event always opened on today.
- The link is styled as the number it was (`table.monthly_calendar .pg-cal-day-add`: inherited colour, underline on hover and focus).

## What does the star mean?
- An unpublished event shows `pg_calendar_unpublished_mark()`: the `*` with title "Not published" and the hidden text "Not published: ", inside the event's link before its name (it stood outside the link and wrapped onto its own line in the month cell).
- When a shown event carries it, one line under the grid reads "* Not published" (`pg_calendar_unpublished_legend()`), panel only. The Status filter's option reads "Not Published" without its own star.
- A new event starts unpublished on purpose (`workflow/decisions-made-product-20.md`).

## How is the filter row laid out?
- The date buttons and the filters share a row from xl up (`xl:col-4` / `xl:col-8`); below xl they stack. View and Status are full width on a phone, `sm:col-5` / `sm:col-7`, then `md:col-2` / `md:col-4`. Before, the Status select was cut to "-T" at 390 px and to 73 px at 1024 px.

Related: docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/calendar-view-date.md, docs/memory/ui/look-icon-buttons.md

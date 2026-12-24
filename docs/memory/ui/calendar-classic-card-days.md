---
name: calendar-classic-card-days
description: The classic dashboard's small Calendars table (widget 20): on which days an event gets its star, an event running over several days or into the month, a removed repeat
module: calendar_month
---

## On which days does the small table mark an event?
- On each of its days in the month shown, as the Calendars screen and the new dashboard's card do; one that began in an earlier month is marked from the 1st. A timed event that ends at midnight does not take the day it ends on (`pg_calendar_occurrence_last_day()`).
- `pg_calendar_small_month_days()` (`includes/fn/calendar_month.php`, pure) lays the rows of `get_calendar()` on the month's days. Before, an event of several days had a star on its first day only, and one that began the month before had none.

## What about a removed repeat?
- No star: it does not take place. The table has no room for the screen's strike-through, so it was marked like a live event.

## What stays as it was?
- The table's markup and its size; a star an event, no names.
- The site's classic calendar page draws an event on its first day only: an open behaviour question (`site-calendar-view-hunt.md`), not decided here.

Tests: `tests/calendar_month_test.php`.

Related: docs/memory/ui/calendar-phone-and-card.md, docs/memory/ui/calendar-month-screen.md

---
name: bug-hunt-areas-calendar-view-screen
description: Bug hunt of the calendar view page (get_calendar_view_screen_content.php and get_calendar(), 2026-12-09, #14663): four faults fixed, what read clean, what was left
module: calendar
---

## Which area was hunted?
- The classic calendar view page: `get_calendar_view_screen_content.php` and the month, week and upcoming views `get_calendar()` draws for it (`includes/fn/calendar.php`). Tests: `tests/calendar_view_date_test.php`, `tests/calendar_session_params_test.php`.

## What did the hunt fix? (#14663)
- With Calendars switched off (Site Settings › Features) the page still drew its calendar, picker and Update button; now it draws nothing, like the calendar widget (`designer/catalog-binding-disabled-no-output.md`).
- `?date=01-01-0005` drew January 2005 with no events, and a five-digit year an empty month: the year is now kept to 1000 to 9999 (`ui/calendar-view-date.md`).
- `?view=upcoming` on a month or week page, or an Upcoming view kept in the session after the page's default changed, held the visitor in a list with no view picker. Now `pg_calendar_view_kind()` gives Upcoming only to an Upcoming page.
- The site's ‹ › month links wrote two `class` attributes in one tag, so `previous` and `next` were lost for a site's CSS.

## What read clean?
- A calendar deleted or taken off the page: the kept `calendar_id` is checked against the page's calendars and falls back to All Calendars; a page with no calendar shows its message.
- Visitors see only published events of the page's calendars; removed occurrences are left out. No calendar is private to a visitor: the page's calendar list is the gate.
- Event names, short descriptions and calendar names are escaped once; the dates and ids in the links go through `h()`.
- Repeats (daily on chosen days, weekly, monthly by date and weekday, yearly), the week start of the site language, the upcoming count, `?date` with no value (This Month).

## What was left?
- An event is shown on its start day only, not on each day it lasts (across midnight or months): the same behaviour question as #14587 for the widget.
- The calendar event view page (`get_calendar_event_view_screen_content.php`) does not check whether Calendars is on: outside this area, issue #14668.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/calendar-view-date.md

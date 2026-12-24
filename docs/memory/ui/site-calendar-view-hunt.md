---
name: site-calendar-view-hunt
description: Bug hunt of the site side of calendars (calendar view, event page, RSS feed, .ics), 2026-12-15: what was fixed, what read clean, what was left
module: calendar
---

## What was the area?
- What a visitor meets: the calendar view page and widget, the calendar event view page and widget, the calendar view's RSS feed (`?rss=true` in `get_page.php`), the event's .ics (`?icalendar=true`). Tests: `tests/calendar_view_feed_test.php`, `tests/calendar_event_page_test.php`.

## What was fixed?
- RSS feed of a calendar view page with no calendar chosen: it listed every published event of every calendar. Now its query comes from `pg_calendar_view_feed_events_query()`, null for no calendar, so the feed is empty.
- RSS feed while Calendars is switched off (Site Settings > Features): it still listed events. Now the no-feed channel with 404, as the .ics answers 404 (`commerce/calendar-event-ics.md`).
- An event with a stored repeat type the calendar cannot expand (empty value) was fed once per repeat on the same date. `pg_calendar_repeat_count()` gives 0 then, for the feed and `get_calendar()` alike.
- .ics of an event in no calendar: "Query failed.". Now refused as not allowed (403).
- Event page (classic and widget) with `?recurrence_number=` past the series' last repeat or on a removed date: it showed that date with places and a Reserve button. Now the not-found message (`commerce/calendar-reserve-occurrence.md`).
- The event's date and time range (event page, cart, order, receipts, campaign token) was English (`date('l, j F, Y')`) on a site in another language. `pg_calendar_event_date_range()` takes the long date from `get_absolute_time()`: translated names, the site's date order.
- The classic event page's panel preview notice was untranslated.

## What read clean?
- Visitors see only published events of the page's calendars; folder access is checked by `get_page.php` before the RSS and .ics answers; the RSS feed is served for a public page only.
- Escaping: names, descriptions, locations and links on both event pages, in the RSS items and the .ics (`pg_ics_text()`).
- Week ranges are padded (`pg_list_period_week()`), the widget's month and week ranges step days with `mktime()`/`strtotime()`, not seconds.
- No PHP 7.1 incompatibility in the calendar modules and pages.

## What was left?
- The RSS feed's `<category>` lists every calendar of the event, also ones the page does not show.
- The widget's `?date=` takes a year from 0001 to 0999 and `mktime()` reads it as 2000 to 2069; the classic page keeps 1000 to 9999 (`ui/calendar-view-date.md`). Page and events agree, so nothing wrong is shown.
- An event of several days in the classic views: decided by the architect (2026-12-24, #19561), it stands on each of its days (`calendar-classic-page-days.md`).

Related: docs/memory/ui/calendar-view-date.md, docs/memory/commerce/calendar-event-ics.md, docs/memory/commerce/calendar-reserve-occurrence.md

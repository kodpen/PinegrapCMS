---
name: calendar-feed-hunt
description: Bug hunt of the calendar subscription address and the calendars it reads (2026-12-16): plan items read for the person, not the site; what read clean
---

## What was the area?
- The Workspace calendar subscription (`includes/workspace/calendar_feed.php`: tasks, coming copies, plan items, days off, approvals as one `.ics`), the own iCal calendar reader (`personal_ical.php`, `ical_zone.php`) and the holiday calendar reader (`workdays.php`: `ws_ical_events()`, `ws_ical_yearly_dates()`).

## What was fixed?
- The plan items of a subscribed calendar were read for the whole site, oldest first, up to `WS_CALENDAR_FEED_LIMIT` (2,000) rows, and only then kept for the person.
- On a site with more plan items than that in the window (60 days back, 400 ahead) the person's later meetings, leave and days off were missing from their calendar.
- Now `ws_calendar_feed_plan_where()` (pure, tests/workspace_calendar_feed_test.php) narrows the read to the company's items, the person's departments' and their own, and to the kinds asked for; `ws_event_applies()` still checks each row.

## What read clean?
- iCalendar output: escaping, folding at 75 octets inside whole characters, whole-day DTEND the day after, a 29 February yearly rule, the ETag and 304, the 404 for every address that opens nothing.
- Own iCal reader: TZID and Windows zone names, DATE and UTC values, EXDATE before COUNT, RECURRENCE-ID moves, nth weekday rules, a long COUNT rule, the jump for a rule begun long ago, events ending at midnight.
- Holiday reader: observances and half days left out, DURATION, moved and left-out years, nth weekday yearly rules, UNTIL and COUNT.

## What was left?
- An own iCal event whose RRULE ends on a DATE while its start has a time (RFC 5545 asks for the same value type) ends at that day's first moment, so an occurrence on that day itself is not shown.

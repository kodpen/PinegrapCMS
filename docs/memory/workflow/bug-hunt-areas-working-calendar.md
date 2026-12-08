---
name: bug-hunt-areas-working-calendar
description: Bug hunt of the working calendar (workdays.php: the week, days off, the next working day, holiday calendar addresses), 2026-12-08, #14306: two faults fixed, what read clean
---

## Which area was hunted?
- `includes/workspace/workdays.php` whole, with the drawer's twin in `assets/js/workspace_recurrence.js` (`dayOff()`, `nextWorkday()`) and the callers in `recurrence.php` and `ws_events_between()` (`schedule.php`).
- Tests: `tests/workspace_working_calendar_test.php` (new), `workspace_holiday_feed_test.php`, `workspace_scheduled_test.php`.

## What was fixed in #14306?
- A holiday calendar address answering with a small gzip that unpacks to gigabytes ran the scheduled run out of memory, and the feed was picked again every run. `ws_holiday_feed_unpack()` unpacks to at most 8 MB, as a person's own calendar already did; an answer that does not unpack is no calendar.
- A yearly day a calendar starts before 1970 (DTSTART 1900) gave a negative time for the unsigned `ws_events.starts_at`: the insert failed silently (or the day landed on 1 January 1970). `ws_holiday_feed_stored_times()` moves such a yearly day to its own date in the first year read (29 February to the last leap year before it).

## What read clean?
- `ws_day_off()` and `ws_next_workday()` (company and department days off, the week mask, the 62-day stop), `ws_holiday_year()` with yearly copies across the year end and skipped days; the JavaScript twin gives the same answers.
- The iCal reader: last Monday of a month, EXDATE, COUNT, INTERVAL, UNTIL as a date-time, a moved first year, DURATION, lower-case names, a monthly rule (first day only, as documented).
- `ws_settings_minutes()`, `ws_settings_mask()`, `ws_settings_hours()`, `ws_holiday_input()`, the card's request reader and buttons; the feed tick (a switched-off personal calendar is marked read and never blocks the site's feeds).

## What was left?
- Saving the working week with no day ticked stores Monday to Friday without a word; a yearly day off longer than a year is accepted. Neither was changed: each is a behaviour choice, not a fault met in use.

---
name: calendar-day-with-times
description: The Calendar View widget's "Day with times" view (default_view daily): seven days to pick from and one day's entries with the places left; how the day is read, what an entry says, the ready layout
module: widgets_calendar_day
---
## What is the "Day with times" view?
- `default_view` `daily` of the Calendar View widget (#20856), for a site with many entries a day: the event loop holds the picked day's entries by start, `calendar.days` the seven days of its week. Code: `includes/fn/widgets_calendar_day.php`, loaded by the renderer alone.
- The view is fixed, as the upcoming one: a month's layout has no strip. The picker offers the calendars alone.
- Before, a month of 25 entries a day was one page of 70,000 pixels on a phone (`commerce/museum-hunt.md`).

## Which day is shown?
- `?date=MM-DD-YYYY` (`pg_calendar_view_date()`), whatever it holds. Without one: today; when nothing of today is left, the next day with an entry, at most 62 days ahead, and `__next_entries` says "Next entries: …". A museum opened at 20:00 showed a day nobody can visit.
- ‹ › step a week and keep the weekday; the strip starts on the first day of the page's language, not on `week_start`.
- `__day_url`, `__prev_url` and `__next_url` carry `rel="nofollow"` here (`__day_url` in every view); the canonical address is the page's own.

## How is the day read?
- Not with `get_calendar()`, which walks whole months: `pg_sw_calendar_day_number()` finds the occurrence from the date itself. Same rows, removed dates and order; the test compares both over 110 days in three time zones.
- One difference on purpose: no look-back limit, so an exhibition of half a year stands on every day (the month view drops one after 62 days).
- 60 entries in a month of 1,800 dates: 13 queries, 14 ms, 34 KB (at most 5 more with ticket kinds, for 1 entry or 60); the monthly view 1,755 queries, 0.7 s, and it cuts at 500 rows (confirmed 1, 2026-12-25). One entry: 13 queries.
- `__day_event_count` is empty on the days not read.

## What does an entry say of its places?
- `pg_sw_calendar_occurrence_details()` reads many dates in a few queries, `pg_sw_calendar_place_values()` answers by the event page's gates: "12 left", "Full" (no places, or its product out of stock), "Closed" once its sale has closed (neither full nor bookable), nothing for one that takes no reservations, has no limit or is over. Never `get_calendar_event()` a row.
- The first ticket kind that can still be bought on the date decides, so "Full" means every kind is (`commerce/event-ticket-kinds-site.md`). Whatever else closes a date joins in `pg_sw_calendar_place_values()`, its columns in the details' first query: nowhere else.
- Tokens, in every view: `__event_places_text`, `__event_is_full`, `__event_is_bookable`, `__event_began_earlier` (one that began before the day: the layout writes its range in place of an hour). The bare number is `__event_spots_left`.
- "Full" has a key of its own, `Full (no places left)`: `Full` alone is "Tam" in Turkish.

## Where is the ready layout?
- The starter `day_times` (`_pg_st_calendar_view()`), in the widget's Layout Template and as a button under Default view while the layout has no `calendar.days` list. The Default layout is not empty in this view, it only steps by weeks.
- Picked and other days are two links with opposite conditions; `__empty_message` may not decide a condition, so the empty line hangs on the flag `no_events`.

## Is the page ever cached?
- No: the renderer keeps the calendar's address in the session, which the page cache refuses (`no-store`); the places are read on each visit.

Tests: `tests/calendar_day_with_times_test.php`. Related: docs/memory/designer/widget-lists-calendar.md, docs/memory/commerce/calendar-reserve-occurrence.md

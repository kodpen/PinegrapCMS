---
name: workspace-holiday-feed-overrides
description: Holiday calendar addresses (ws_ical_events()): which yearly rules stay one yearly row and which are read as their days (BYDAY, UNTIL, COUNT, INTERVAL, EXDATE, a moved year); DURATION; cancelled days
---

## What went wrong with a moved year?
- Google and Outlook export a yearly day with one year moved as two VEVENTs with the same UID: the master (RRULE:FREQ=YEARLY) and an override with RECURRENCE-ID. `ws_holiday_feed_sync()` keys the read events and the `ws_events` rows (`feed_uid`) by uid, so the later block won: the moved year replaced the yearly row and the day off vanished in every other year (or the moved year was lost).
- An override gets the uid `<UID>|<RECURRENCE-ID digits>` (clipped to fit `feed_uid` VARCHAR(191)).

## When is a yearly rule one yearly row?
- Only when it is the same date for ever: FREQ=YEARLY, INTERVAL 1, no UNTIL or COUNT, BYMONTH/BYMONTHDAY (if any) the first day's own, no EXDATE and no moved year (`ws_ical_rule_same_day()`). The row has `yearly = 1` and `ws_events_between()` brings it into every year.

## And any other yearly rule?
- Read as its days by `ws_ical_yearly_dates()`, each a one-off row with the uid `<UID>|<Ymd>`, up to the sync window's end (`$until` of `ws_ical_events()`, the sync passes today + `WS_HOLIDAY_FEED_AHEAD_DAYS`): BYMONTH with BYDAY and a week number (`4TH`, `-1MO`), UNTIL, COUNT, INTERVAL. A year left out (EXDATE) or moved (RECURRENCE-ID) is not given. Later years arrive on the next daily read.
- Also a BYMONTHDAY below 0 (the last day of February) and one BYSETPOS over the BYMONTHDAY of one month ([[end-of-month-hunt]]).
- A rule it does not follow (BYSETPOS on weekdays, BYYEARDAY, BYWEEKNO, BYDAY without a number) gives its first day only, as the personal reader does.
- Why: before this hunt (2026-11-29, bug hunt `working-calendar`) every FREQ=YEARLY was one fixed-date row: Thanksgiving (`BYMONTH=11;BYDAY=4TH`) read on 27 Nov 2025 fell on 27 Nov every year (2026's is the 26th), a rule that ended counted for ever, and a moved or left-out year kept its old date as a day off, so repeating tasks moved off working days.
- A feed whose day turns from yearly to its days loses the yearly row on the next read, with any "left out" choice made on it; each day row can be left out on its own.

## What if the file is cut off?
- `ws_ical_is_whole()` (holiday and personal reader): a text whose last calendar has no `END:VCALENDAR` is refused and the last good reading stays, with the error on the card. `api_http_request()` keeps the first 4 MB of an answer without saying so; before #17571 the days after the cut were deleted.

## Other rules of the reader?
- An all-day event with no DTEND and a DURATION (`P3D`, `P1W`) lasts its days (capped at 367).
- An event with `STATUS:CANCELLED` is no day off and is left out, as the personal reader (`workspace-personal-ical.md`) already did.
- Tests: `tests/workspace_holiday_feed_test.php`.

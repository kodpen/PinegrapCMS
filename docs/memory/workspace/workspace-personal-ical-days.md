---
name: workspace-personal-ical-days
description: Which days and Today lines show a person's own iCal events (ws_personal_ical_touches()), all-day repeats across a clock change, rules begun years ago, the gzip limit
---

## On which days is an event of a person's own calendar drawn?
- `ws_personal_ical_touches($event, $day_start, $day_end)` decides for the Work Calendar (`ws_personal_ical_place()`) and the Today card (`ws_home_calendar()`): `starts_at < day end` and `ends_at > day start`, the end being the moment the event stops; an event with no length counts at its start.
- Before, both used `ends_at < day start` / `>= start`, so an event until midnight (22:00–00:00) was also drawn on the next day as a "00:00" line, and on the next day's Today card. The Work Calendar's plan items had the same fault (`workspace-calendar-month-days.md`).

## How does a repeating all-day event end?
- At 23:59:59 of its last calendar day: `ws_personal_ical_events()` turns its length into whole days (`round(length / 86400)`) and adds them to each occurrence with `modify('+N days')`.
- Before, the master's length in seconds was added: an occurrence on the 23-hour day of spring forward ended at 00:59:59 of the next day (drawn on two days), one on the 25-hour day of fall back at 22:59:59.
- Test: `tests/workspace_personal_ical_test.php` (midnight end, clock change in Europe/Berlin).

## Is a repeating event that began years ago still drawn?
- Yes: without COUNT, `ws_personal_ical_events()` starts its walk at the last period that cannot reach the window (step taken at its longest: 1, 7, 31 or 366 days × INTERVAL); with COUNT it walks from DTSTART, since COUNT counts from the first occurrence, over up to 500 + COUNT periods (COUNT bounded at 100,000), so `DAILY;COUNT=1000` begun two years ago still reaches the window. `WS_PERSONAL_ICAL_REPEAT_MAX` (500) bounds the occurrences kept in the window.
- Before, the 500 cap counted periods from DTSTART: a daily rule older than 500 days (weekly 500 weeks, monthly ~41 years) gave nothing while the feed read "synced" (#9670, issue #9662). Test: `test_workspace_personal_ical_old_rule_in_window`.

## Which repeat rules are read?
- DAILY, WEEKLY (with BYDAY), MONTHLY and YEARLY with INTERVAL, COUNT and UNTIL; MONTHLY on the nth weekday (`BYDAY=2TU`, `-1FR`, or one weekday with `BYSETPOS=2`, `ws_personal_ical_nth_weekday()`); a BYMONTHDAY or BYMONTH equal to the start's own day or month, as Outlook writes them, is the plain rule; a month's last day by `BYMONTHDAY=-1` or BYSETPOS ([[end-of-month-hunt]]).
- A weekly rule's week starts on its WKST (Monday when left out): with INTERVAL=2, WKST=SU and BYDAY=SU,MO, as Google and Outlook write a fortnightly event for a week that starts on Sunday, the Sunday and the Monday after it come in the same fortnight. Before, that Monday came a week late. Test: `test_workspace_personal_ical_week_start`.
- `FREQ=DAILY` with plain weekdays in BYDAY (`MO,WE,FR`, what the site's own event file writes) is read as the weekly rule on them (#22477); with an INTERVAL over 1 it is not followed.
- Any other rule gives its first occurrence only. Before PR #13576 the Outlook and nth-weekday forms did too, so a monthly meeting begun years ago never showed.

## Why is a gzip body unpacked with a limit?
- A body that starts with the gzip magic bytes is unpacked with `gzdecode($body, 8 MB)`; above that it stays packed and the read fails with "did not answer with a calendar". The download is capped at 4 MB, but 4 MB of gzip can unpack to gigabytes and stop the job that reads every calendar.

## What was hunted in personal_ical.php and found clean?
- Address check (https/webcal, no credentials, no local names or blocked IP literals) with `api_http_request()` resolving again and following no redirects; errors never name the address.
- RRULE (INTERVAL, COUNT, UNTIL, weekly BYDAY, the 31st and 29 February skipped), EXDATE and RECURRENCE-ID matched by moment across zones; timed repeats keep their wall-clock time across a clock change.
- Only the reader's own layer is shown (person filter 0 or themselves; Today card for the session user); every card action goes through the owner filter; texts are escaped with `h()`.

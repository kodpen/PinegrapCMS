---
name: time-zone-window-last-second
description: getTransitions($from, $to) leaves out a clock change on $to itself; the sales report asks to $to + 1, quiet hours need no change; the symptom and the tests
module: quiet_hours
---

## What is the trap?
- `DateTimeZone::getTransitions($from, $to)` treats `$to` as exclusive: a clock change on the very second `$to` is not listed (PHP 8.3, checked with Europe/Berlin). A caller whose window includes `$to` misses it. Same fix as `pg_site_time_shifts()` (`includes/fn/site_time_sql.php`, PR #16636).

## What changed in the sales report?
- `api_reports_sales_zone_offsets($from, $to, $zone)` (`includes/api/resources/reports.php`) asks `getTransitions($from, $to + 1)` and skips an entry after `$to`, so a PHP that counts the end gives the same answer. The query's window is inclusive (`order_date <= to`).
- Symptom before: with `to` on a change, an order stored on that very second kept the old offset. In America/Santiago (2026-04-05 03:00 UTC, Sunday 00:00 back to Saturday 23:00) it was put on Sunday instead of Saturday. Test: `test_api_reports_sales_change_on_the_windows_last_second` in `tests/api_reports_test.php`.

## Does quiet hours have the same miss?
- No, unchanged. `pg_quiet_hours_left()` (`includes/fn/quiet_hours.php`) looks for changes from the local midnight to 10 days later, two days past the last range end it tries (day 8). A change on that end second could only be the end of quiet if quiet lasted past the 8-day look ahead, which returns 0 anyway.
- Guard test: `test_quiet_hours_change_on_the_lookup_windows_last_second` in `tests/quiet_hours_test.php` (America/Havana, whose change on 2026-03-08 00:00 local falls exactly 10 days after 26 February's midnight).

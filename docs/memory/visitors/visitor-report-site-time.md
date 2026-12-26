---
name: visitor-report-site-time
description: Why the Visitor Report's year/month/day groups and Date filter go through pg_site_time_sql(): the fixed session offset, daylight saving shifts per row, the window, what is left
module: site_time_sql
---

## What was wrong?
- `init.php` sets the MySQL session to the site's offset at request time (`SET time_zone = date('P')`), not to a named zone: many hosts lack MySQL's time zone tables (deliberate; switching to a named zone is an architect question).
- In a daylight saving zone `FROM_UNIXTIME()` therefore read every timestamp from the other season an hour off. Europe/Berlin on 30 Oct 2026 (+01:00): a visit at 1 Oct 00:20 CEST grouped as 30 September, the default 31-day report showed a day outside its own heading, and `Date = 10/01/2026` dropped the first hour of 1 Oct and took the first hour of 2 Oct. The window (`mktime()`), its heading, the CSV Date column and the daily summary (`strtotime()`) all follow DST, so only the raw-row groups were off. Zones without DST (Turkey) were never affected.

## What does pg_site_time_sql() do?
- `includes/fn/site_time_sql.php`, pure. `pg_site_time_shifts($from, $to, $zone, $now)` lists, from `DateTimeZone::getTransitions()`, the shift (zone offset at that moment minus the offset the session has, `pg_site_session_offset()`) per segment of the window, equal neighbours merged.
- `pg_site_time_sql($column, $format, $from, $to)` gives `FROM_UNIXTIME(col, fmt)` when every shift is 0, `FROM_UNIXTIME(col + d, fmt)` for one shift (a window wholly in the other season), else `FROM_UNIXTIME(CASE WHEN col < t1 THEN col + d0 ... ELSE col + dn END, fmt)`.
- A shift back is written `CAST(col AS SIGNED) - d`: `order_date` and `start_timestamp` are INT UNSIGNED, and MySQL stops the whole query with "BIGINT UNSIGNED value is out of range" when `col - d` goes below 0 (a 0 timestamp). Signed, such a row reads NULL (bug hunt, see #14630).
- A row outside the window takes the nearest end's shift, so the window must hold every row the query reads.
- The window is inclusive at both ends: `getTransitions()` leaves out a change on its end second, so the helper asks it up to `$to + 1`. Before, a row stored on the very second of a change at `$to` kept the old season's shift, an hour off (tests hunt, `tests/site_time_sql_test.php`).

## Which window does the report give it?
- The date changer's `$start_timestamp` / `$stop_timestamp`; with a Date filter (which replaces that range) `MIN(visitors.start_timestamp) WHERE start_timestamp > 0` (indexed) through `time()`: one visit stored with 0 would otherwise collapse the window to now and drop every shift. Used for the Date filter operand and `get_summarize_by_column()`'s year, month and day.

## Does the Order Report do the same?
- Yes (PR #8522): `view_order_report.php` reads its Date filter operand and `get_summarize_by_column()`'s year, month and day through `pg_site_time_sql('orders.order_date', ...)`. The window is the date changer's range, or with a Date filter `MIN(order_date) WHERE order_date > 0` (indexed) through `time()`. `get_summarize_by_column()` keeps the same `($summarize_by, $from = null, $to = null)` signature in both reports, since static analysis compares the two. Test: `tests/order_report_site_time_test.php`.

## Which other helpers are there?
- No window (a record of any age): `pg_site_datetime_sql($column)`, a DATETIME with every change since 2000. A count by day: `pg_site_day_number_sql($column, $from, $to)` and `pg_site_day_number_start($day)`. A site-clock DATETIME as a timestamp: `pg_site_unixtime_sql($column, $from, $to)`. PR #17906.

## What is still on the fixed offset?
- Nothing known. Who uses the helpers and what was read clean: `data/site-other-time-zone-hunt.md`.

Related: docs/memory/data/mysql-session-offset.md, docs/memory/visitors/visitor-rollup-backfill-runtime.md, docs/memory/visitors/visitor-report-sql-pitfalls.md

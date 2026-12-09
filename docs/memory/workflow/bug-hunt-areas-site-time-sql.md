---
name: bug-hunt-areas-site-time-sql
description: Bug hunt of pg_site_time_sql() and the Order / Visitor Report days read in the site's own time (2026-12-09): unsigned shift-back error and zero visit time fixed, what read clean
module: site_time_sql
---

## What was read?
- `includes/fn/site_time_sql.php`, its callers `view_order_report.php`, `view_visitor_report.php`, `includes/fn/order_report.php`, `includes/fn/visitor_report.php`, and `init.php`'s `SET time_zone = date('P')`.
- Cases: a timestamp on each side of a change, a range across it, a zone without DST, UTC, Istanbul before 2016, Lord Howe (30-minute DST), Adelaide (+09:30), Kathmandu (+05:45), no MySQL zone tables, year/month/day grouping, 0 and NULL timestamps.

## What was fixed?
- Report query failed (SQL error 1690) when a shift is negative and a row's timestamp is below it (0): `orders.order_date` and `visitors.start_timestamp` are INT UNSIGNED, so `col - 3600` is refused. Met on a Turkish site with orders from before Sept 2016 (Istanbul +02:00 winters, shift -3600 all year) and any order with `order_date = 0` under a Date filter, or a DST site read in summer. Now `CAST(col AS SIGNED) - n`; such a row reads NULL.
- Visitor Report with a Date filter: its window started at `MIN(start_timestamp)` without `> 0`, so one visit stored with 0 collapsed the window to now and every row lost its DST shift. Now `WHERE start_timestamp > 0`, as the Order Report.
- Tests: `tests/visitor_report_site_time_test.php` (signed shift back, odd-offset zones, the window query).

## What read clean?
- Transition at the window's first second (`ts <= $from` skipped, its offset already in the first segment); `col < until` gives the old shift up to the change; equal neighbours merge.
- Half-hour and 45-minute zones: shifts are seconds, `date('P')` gives `+05:45`. No MySQL zone tables needed: only fixed offsets are used.
- NULL `order_date`: `NULL - n` is NULL, no error. A row outside the window takes the nearest end's shift, as documented; the date changer's WHERE keeps every row inside.
- No week grouping exists in either report; year and month at the edges follow the same shifted day.

## What was left?
- `view_orders.php` sparkline, API sales report and the rollup backfill still read on the fixed offset (named in `visitors/visitor-report-site-time.md`); outside this area.

Related: docs/memory/visitors/visitor-report-site-time.md, docs/memory/workflow/bug-hunt.md

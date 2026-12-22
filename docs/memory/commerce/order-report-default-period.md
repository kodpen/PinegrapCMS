---
name: order-report-default-period
description: Order Report: the period it opens on is 31 calendar days ago to today (pg_order_report_default_range()), also across a clock change; the screen reads the clock once
module: order_report
---

## Which period does the Order Report open on?
- `pg_order_report_default_range($now)` (`includes/fn/order_report.php`): from 31 calendar days before today, to today. It is used when the session holds no range for the report; a ready report opens on its own days instead (`order-report-ready-strip.md`).
- The start day is counted with `pg_calendar_days_later()` (`recurring-calendar-days.md`).

## What was wrong before?
- The start was `time() - 2678400`. In the 31 days after the clocks went forward, a report opened between 00:00 and 01:00 started 32 days ago; after they went back, between 23:00 and 24:00, 30 days ago (#17910).
- Month, day and year were each read from a clock of their own, so a page opened at midnight could mix two days.

## How does the screen read today?
- `view_order_report.php` takes `$report_now = time()` once: the default period, a ready report's days and the current year, month, week and day links all use it. The previous and next links step from the range on screen with `mktime()`, so a clock change does not move them.

## Which other report screens were read?
- The visitor report takes one `$report_now`; the shipping report steps its dates with `strtotime('±N day')` and rounds the day count. Both read clean.
- The list screens' default (`pg_list_period_default()`: orders, commissions, submitted forms, contacts) still subtracts 2678400 seconds; it has an issue of its own.

Test: `tests/order_report_default_period_test.php`.

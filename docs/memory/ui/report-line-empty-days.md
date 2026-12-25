---
name: report-line-empty-days
description: The line of the order and visitor reports draws the days, months and years without an order or a visitor at zero, over the report's own period up to today
module: report_view
---

## What does the line show where nothing was sold?
- Zero. `pg_report_view_time_filled()` (`includes/fn/report_view.php`) puts in the years, months or days that no group stands for, between the groups and out to the period on the screen, never past today.
- The visitor report adds none before its first group: older visits may only have been cleaned up.
- Before, only days with an order were points: a shop closed from October to April had a straight line from September to May, and in winter the line ended at the last sale, at the edge of the chart, as if it went on.

## When are no points added?
- The report does not start with year (then month, then day), its groups are not in time order, or the line would pass 1,100 points (`PG_REPORT_VIEW_LINE_POINTS`): then the gaps alone, else nothing.
- The table under the chart lists only what was sold.

Tests: `tests/seasonal_shop_hunt_test.php`, `tests/report_view_test.php`.

Related: docs/memory/ui/report-view.md

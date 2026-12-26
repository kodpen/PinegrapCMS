---
name: report-line-date-names
description: How the points of a report's line are named: a day as the site writes a date ("Tue 24 Nov 2026"), a month with its year after it ("November 2026"), on the order and the visitor report
module: report_view
---

## How is a point under the chart named?
- `pg_report_view_date_name()` (`includes/fn/report_view.php`) writes it from the date levels the report starts with, whatever order they were picked in:
  - year, month and day: the date text of the period above the chart, `get_absolute_time()` with type date ("Sal 24 Kas 2026", "Tue Nov 24 2026" on a month-first site).
  - year and month: the month's name, then the year ("Kasım 2026"), as the ERP reports name a month.
  - month and day without a year: the day and the short month in the site's order.
  - anything else, or a group that is no date: the levels' names in the picked order.
- The days put in at zero take the same names (`report-line-empty-days.md`).

## What did it fix?
- The levels' names were joined as they stood: "2026 Kasım 24" in Turkish, "2026 November 25" in English, under a period that read "Sal 24 Kas 2026" (bug #20982). The Visitor Reports drew their line by the same code.

## What stays as it is?
- The table under the chart nests its levels, so a year, a month and a day stand there each in its own row; the export writes a column a level.

Tests: `tests/report_view_test.php`, `tests/seasonal_shop_hunt_test.php`.

Related: docs/memory/ui/report-view.md

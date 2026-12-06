---
name: cloudflare-tools-read-dates
description: Which dates Cloudflare Tools asks for: the analytics day groups (UTC dates, N + 1 of them), the Zone Logs range (UTC dates) and the audit log's exclusive before date
module: cloudflare_tools
---

## Which dates do the analytics reads ask for?
- `pg_cloudflare_analytics_range()`: a preset runs from N days ago to today, N + 1 dates, and the day-group reads ask `limit` = that count (before #5161 `limit: N`, so Cloudflare left one date out, in no set order).
- The preset dates are UTC dates (`gmdate()`, #13452), as Cloudflare groups its days: in the site's time zone a site west of UTC lost today's traffic each evening. A custom range keeps its dates. Date and period values from the request are used only when they are strings (an array was a PHP 8 TypeError).

## Which dates does the Zone Logs card ask for?
- `pg_cloudflare_log_range()`: the chosen Start Date and End Date when both are Y-m-d strings, else the last seven days up to today as UTC dates, for the audit log and the firewall read alike; the form shows the dates that were read. Before, the default used the site's time zone, so a site west of UTC lost the events after UTC midnight each evening.

## Which dates does the audit log read ask for?
- The Audit Logs API returns logs older than `before`, so the read asks `pg_cloudflare_audit_before($end)`, the day after the end date (#13452). Before, the default list (last seven days up to today) never showed today's changes, such as a switch just toggled.

Pinned by `tests/cloudflare_analytics_range_test.php` and `tests/cloudflare_failed_reads_test.php`.

Related: docs/memory/platform/cloudflare-tools-failed-reads.md

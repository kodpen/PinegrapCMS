---
name: cloudflare-tools-read-dates
description: Which dates the Traffic figures of Cloudflare Tools ask for: UTC dates, N + 1 day groups for the periods 24 hours, 7 days and 30 days
module: cloudflare_tools
---

## Which dates do the analytics reads ask for?
- `pg_cloudflare_analytics_range($days, $now)`: from N days ago to today, N + 1 dates, and the day-group reads ask `limit` = that count (before #5161 `limit: N`, so Cloudflare left one date out, in no set order).
- The dates are UTC dates (`gmdate()`, #13452), as Cloudflare groups its days: in the site's time zone a site west of UTC lost today's traffic each evening.
- N comes from `pg_cloudflare_period()`: 1, 7 or 30. The custom range and its date boxes left with CK3 (`cloudflare-tools-page.md`), and with them the Zone Logs range and the audit log's "before" date.

Pinned by `tests/cloudflare_analytics_range_test.php`.

Related: docs/memory/platform/cloudflare-tools-failed-reads.md, docs/memory/platform/cloudflare-tools-page.md

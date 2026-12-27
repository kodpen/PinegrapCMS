---
name: page-vitals-figures
description: Page speed figures from page_vitals_hourly: the p75 estimate from buckets and sums, the figures of a row, site / pages / trend readers, the reports/vitals API route and MCP tool
module: page_vitals
---

## How is the p75 worked out without raw values?
- `pg_vitals_p75($metric, $good, $needs, $poor, $sum)` (pure): rank = 0.75 × samples, placed in its bucket. Good is taken as uniform from 0 to the good threshold, needs work as uniform between the thresholds. The poor bucket is open, so it gets the mean the sum leaves after the other buckets are counted at their middles, as an exponential tail above the poor threshold.
- A bucket that holds every sample reads its mean straight from the sum (all-good INP spread over 20-100 ms gives about 80, not the 150 of a blind 0-200 spread).
- With good and needs-work samples and no poor one, the good bucket spreads over 0 to twice the mean the sum leaves it (needs work taken at its middle), capped at the threshold: a site whose views mostly have no layout shift reads CLS near 0, not the 0.08 a spread over 0-0.1 gave (bug hunt 2026-12-05).
- One sample is read back as it is: a page measured once shows its own figure (bug hunt 2026-12-19).
- Accuracy (`tests/vitals_figures_test.php`): within 10 % and the same rating on a flat 0.5-6.5 s spread and on a long-tailed one; within 800 ms on a narrow 8-12 s poor band. It is an estimate, and the API says so.
- Why no stored percentile: `visitors/high-volume-counter-rules.md` (no percentile over raw rows; WV1 keeps no raw rows).

## What does a figure carry?
- `pg_vitals_figures($row)`: `views` (beacons) and per figure `samples` (sum of its buckets, not views: INP has none without an interaction), `p75`, `mean`, `good_share`, `needs_share`, `poor_share` (0-1, 4 places, `pg_vitals_share()`: only all is 1 and only none is 0); null without samples.

## Which readers are there?
- `pg_vitals_site($from, $to, $device)`, `pg_vitals_trend()` (per day, days without beacons left out), `pg_vitals_site_and_days()` (both from one read; the Speed section and `reports.vitals` use it), `pg_vitals_pages($from, $to, $order, $limit, $device)`. Days are `Y-m-d` checked by `pg_vitals_where_sql()`; an unknown device means all.
- Pages: every page of the window summed in SQL (`GROUP BY page_id`, names read from `page` for the listed pages alone, '' and `deleted` true when the page row is gone), the p75 order taken in PHP by `pg_vitals_sort_pages()`: highest p75 of `lcp`/`inp`/`cls` first, pages without samples of it last, ties to more beacons then lower id; or `views`.
- Nothing before the step has run (`pg_vitals_ready()`): empty figures.

## Why are the days grouped by `TO_DAYS(day)`?
- With `GROUP BY day` the server walks `idx_day_page` and fetches each row by itself: a year of 350,000 rows took 4.3 s on MariaDB and 3.7 s on MySQL, 0.9 s on both when it reads the table through ([[visitor-screens-measured-large]], PR #21530).

## What does the API give?
- `GET /reports/vitals` (`reports.vitals`, scope `visitors:read`, `includes/api/resources/reports.php`, object `VitalsReport`): `from`, `to`, `device`, `order`, `site`, `days`, `pages` (`limit` 1-100, default 10). Window by `api_visitors_window()`, at most 400 days. 503 `service_unavailable` before the database update.
- The MCP tool `reports_vitals` comes from the route (`api/api-mcp-server.md`).

## Who else reads them?
- The Speed section (`visitor_vitals.php`, `ui/visitors-speed-section.md`) and the dashboard `perf` card's page load tile.

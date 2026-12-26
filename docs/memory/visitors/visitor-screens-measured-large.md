---
name: visitor-screens-measured-large
description: Seconds of every visitor screen, report and export with a million visits over two years on MariaDB and MySQL (2026-12-26): what was over 1 s, its slowest query, what was mended
module: page_vitals
---

## How was it measured?
- 1,000,000 visits over 730 days in monthly partitions, 2.0 M `visitor_content_hourly`, 700,000 `page_vitals_hourly`, 427,000 `visitor_stats_daily` rows, 2,000 pages, retention off (every visit kept). MariaDB 10.11.14 and MySQL 8.0.46 with a 128 MB buffer pool. Seconds are MariaDB / MySQL, one opening.

## Which screens were over 1 s?
- Visitors overview: 7 days 1.4 / 0.8, 30 days 4.2 / 2.6, 90 days 8.1 / 15.8, a year 28 / 33, two years 41 / 49. Page views by page and page speed take nearly all of it.
- Visitor search, page speed and AI addresses (`visitor_search.php`, `visitor_vitals.php`, `visitor_ai.php`) lead to the overview: 3.2 to 4.1 / 2.3 to 2.6.
- Reports over two years: 1.1 to 3.7 / 0.7 to 8.4 for most groupings; device 5.8 / 4.3, referring address 12.4 / 14.8 (62 MB of rows).
- CSV export of two years: 26 / 26 without a grouping, 33 / 38 by year, month and day.
- Under 0.2 s: the saved reports list, one visit, the start page, every ready report over 30 days.

## What was mended (PR #21530)?
- Page speed: the site's figures and the days come from one read, grouped by the day's number; page names are read for the listed pages ([[page-vitals-figures]]).
- A report by year, month and day alone adds the visits up by quarter of an hour first (`pg_visitor_report_date_groups_sql()`), so the date is worked out once a quarter. A zone change that is not on a quarter (St John's until 2011) keeps the plain query.
- The detail pager's count is the sum of the groups, no second `COUNT(*)`.
- `get_absolute_time()` made its table of month and day names, about 60 `lang()` calls, for every date. `pg_date_names()` keeps the software language's for the request; every long list and export gains.

## What stays over 1 s, and why?
- A report over two years with every visit kept scans a million rows: 0.9 / 0.7 s is the floor. It reads raw rows on purpose ([[visitor-daily-summary]]).
- MySQL 8 grouping by a text column (landing page, city, search terms): 0.9 s with one sum, 5 to 6 s from two sums on, in any range of groups; `internal_tmp_mem_storage_engine = MEMORY` gives 1.6 s but needs a server right. Grouping by a checksum first gains a third at most, so it was left.
- Referring address: 60,000 long texts, 62 MB of page. Grouping by `http_referer_id` first halves MySQL and slows MariaDB, and may change which spelling of an address is shown; left.
- The rest of the overview is the page lists of `includes/fn/visitor_pages.php`.

## Tests?
- `tests/visitor_report_hunt_test.php`, `tests/date_language_pattern_test.php`, `tests/vitals_figures_test.php`.

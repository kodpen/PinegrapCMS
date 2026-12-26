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

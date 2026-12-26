---
name: visitors-large-site
description: Visitors and Content review on a site with 50,000 pages and 6.5 million hourly content rows: what took the time, how the views are read now, the figures on MariaDB and MySQL
---

## Why was Visitors slow on a very large site?
- Its content lists grouped `visitor_content_hourly` with the recorded page name in the grouping or in a `MAX()`. A name is up to 400 bytes a row, so the temporary table left memory: 3.2 s for 350,000 rows on MariaDB, where grouping by numbers takes 0.4 s (#21392).
- The raw reads of `visitors` (68 for one opening) took 2.8 s only while the daily summary was empty; filled, as on a real site, they take 0.14 s.

## How are the views read now?
- `pg_visitors_content_lists()` adds each list up by page or item id (`pg_visitors_content_sums()`), then names all lists in one read (`pg_visitors_content_names()`). Pages without an id are read by name apart: at most one bucket an hour. The earlier period asks no names.
- A product sum compares `CONCAT(item_type, '')`, so the server stays on `idx_date_content`; `idx_item_date_views` lacks the page, and MariaDB picked it at 7.5 s for 0.8.
- The names go through the table by its id, first to last bucket of the listed rows, unless that passes more than 20 buckets for one asked (`pg_visitors_content_in_order()`): then by the index, a fetch for each bucket.
- Where the name itself is the key (`pg_visitor_pages_views()`, `pg_visitor_top_content()`) the rows are first added up by page, item and plain checksums (`pg_visitor_content_parts_sql()`), then by `pg_visitor_name_group_sql()`, checksums of the name as its collation compares it; the name comes from the first row of the group.
- Never put `item_type` itself in a grouping of many rows: MySQL 8 takes 4.7 s where `CRC32(item_type)` takes 1.3.
- A result is never named as a column of the table: MariaDB warns 1052 (ambiguous) on every load.
- A new list over this table: numbers in GROUP BY, names for the rows shown.

## Why was Content review slow on MySQL?
- The visits of all pages were joined to the rows and to the count: 409 s (#21389). A batch now reads the visits of its own pages (`pg_content_review_list_views()`); the count and a selection read none.
- Sorted by views, offered only by the filters that read `content_review`, each page of the filter is asked through the index on the page. The list table driver takes that SELECT from the branch's `sorted` (`pg_list_table_branch_sql()`).

## What did it change?
- Seconds of the page, MariaDB 10.11.14 / MySQL 8.4.6, 128 MB buffer pool. After 1 has the old indexes, after 2 `idx_date_content`.

| | Before | After 1 | After 2 |
|---|---|---|---|
| Visitors, 7 days | 10.7 / 4.3 | 2.8 / 5.3 | 2.2 / 2.8 |
| Visitors, 30 days | 39 / 14.6 | 10.2 / 11.8 | not measured |
| Content review, All | 3.3 / 409 | 0.22 / 0.76 | 0.25 / 0.51 |
| Pages by Impact | - | 4.3 / 3.0 | 1.5 / 1.7 |

## What does the index cost?
- `idx_date_content` (`stat_date`, `item_type`, `item_id`, `page_id`, `stat_hour`, `views`) in place of `idx_date_views`: 176 / 196 MB for 139 / 155 at 6.5 M rows. The three-column (`stat_date`, `page_id`, `views`) was tried too: it serves the sum per page, not Visitors.
- Eight writers at once, page views a second, median of 8 rounds, before and after: new rows 7,205 and 7,745 on MariaDB, 5,202 and 5,070 on MySQL; an hour already counted 10,065 and 10,873, 6,426 and 6,407. No difference beyond the spread.
- Built in 8.9 / 6.4 s beside four writers: no write failed, the longest took 47 / 20 ms.

## What is still slow?
- The reads that need the name of every row, 30 days (1.45 M rows): `GET /reports/pages` 3.1 / 4.1 s and `GET /reports/top-content` 2.9 / 3.9 s with `idx_date_content`; the old code took 13.8 / 3.3 and 9.9 / 3.7 s. No index holds the name. Reading the rows by id instead of by date gained nothing.

Tests: `tests/visitor_content_reads_test.php`, `tests/content_review_traffic_test.php`.

Related: docs/memory/visitors/visitors-content.md, docs/memory/ui/list-table-branches.md, docs/memory/data/list-reader-indexes.md

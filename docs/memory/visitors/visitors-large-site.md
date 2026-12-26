---
name: visitors-large-site
description: Visitors and Content review on a site with 50,000 pages and 6.5 million hourly content rows: what took the time, how the views are read now, the figures on MariaDB and MySQL
---

## Why was Visitors slow on a very large site?
- Its content lists grouped `visitor_content_hourly` with the recorded page name in the grouping or in a `MAX()`. A name is up to 400 bytes a row, so the temporary table left memory: 3.2 s for 350,000 rows on MariaDB, where grouping by numbers takes 0.4 s (#21392).
- The raw reads of `visitors` (68 for one opening) took 2.8 s only while the daily summary was empty; filled, as on a real site, they take 0.14 s.

## How are the views read now?
- `pg_visitors_content_read()` adds up by page or item id, then reads the names of the rows of the list (`pg_visitors_content_names()`). Pages without an id are read by name apart: at most one bucket an hour. The earlier period asks no names.
- Where the name itself is the key (`pg_visitor_pages_views()`, `pg_visitor_top_content()`) the grouping is `pg_visitor_name_group_sql()`, checksums of the name as its collation compares it, and the name comes from the first row of the group.
- A result is never named as a column of the table: MariaDB warns 1052 (ambiguous) on every load.
- A new list over this table: numbers in GROUP BY, names for the rows shown.

## Why was Content review slow on MySQL?
- The visits of all pages were joined to the rows and to the count: 409 s (#21389). A batch now reads the visits of its own pages (`pg_content_review_list_views()`); the count and a selection read none.
- Sorted by views, offered only by the filters that read `content_review`, each page of the filter is asked through the index on the page. The list table driver takes that SELECT from the branch's `sorted` (`pg_list_table_branch_sql()`).

## What did it change?
- Seconds of the page, MariaDB 10.11.14 / MySQL 8.4.6, 128 MB buffer pool, the indexes as before.

| | Before | After |
|---|---|---|
| Visitors, 7 days | 10.7 / 4.3 | 2.8 / 4.4 |
| Visitors, 30 days | 39 / 14.6 | 10.2 / 11.8 |
| Visitors, last month | 16.8 / 8.7 | 3.7 / 6.9 |
| Content review, All | 3.3 / 409 | 0.22 / 0.6 |

Tests: `tests/visitor_content_reads_test.php`, `tests/content_review_traffic_test.php`.

Related: docs/memory/visitors/visitors-content.md, docs/memory/ui/list-table-branches.md, docs/memory/data/list-reader-indexes.md

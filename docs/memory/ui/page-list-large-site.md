---
name: page-list-large-site
description: The Pages list on a site with 50,000 pages and two years of visits: how the visits behind Impact are read, the figures on MariaDB and MySQL, what takes the time that is left
module: page_list
---

## Why was the Pages list slow on a site with very many pages and visits?
- Every read of the list joined the visits of all pages over the Impact window (`pg_seo_traffic_join()`), to print 100 rows. The rows of a batch need the visits of their own pages only.
- The sum grouped by the bare `page_id`, so the servers walked the index `idx_page_date` page by page and read each row from another place of the table. MySQL did it for the count and again for the rows: 398 s.
- How bad it is depends on the visits of the last 30 days, not on the pages: with 200,000 rows of them MariaDB took 0.9 s, with 1.5 M 2.6 s.

## How are the visits read now?
- As on Products (`product-list-large-shop.md`): the joins of the list are the `joins` of the list table driver (`pg_page_list_joins()`), and a row's visits are read for the batch (`pg_page_list_impacts()`, `pg_seo_traffic_views('page', $ids)`).
- Only a list sorted by Impact sums every page. It asks the join with `$whole`, which says `page_id + 0` in the select and in GROUP BY, so the table is read through once: 1.7 s where the bare column ran past 12 s on both servers.
- Never `$whole` for a read that stops after a batch: MariaDB looks up the pages of the batch alone there, and Content review went from 1.7 to 3.3 s with it. It and the File Manager's Pages keep the bare column.
- The RSS view's two joins are one entry, `form_fields`: they repeat a page, so only its condition may name it, and the list stays grouped (`group`).
- A selection (`pg_list_table_selected_ids()`) and a row drawn again after a quick edit (`pg_list_table_record_row()`) read only the joins they name (`pg_list_table_from_for()`), on every list with `joins`.

## What did it change?
- Seconds of the page. 50,000 pages, 627 folders, 6.4 M rows in `visitor_content_hourly`, 1.5 M of them of the last 30 days, 128 MB buffer pool. Before is one reading, after the median of three.

| | MariaDB 10.11.14 | MySQL 8.4.6 |
|---|---|---|
| First page | 2.6 / 0.4 | 398 / 0.4 |
| Next page | 1.8 / 0.02 | not measured / 0.03 |
| Sorted by name | 2.7 / 0.6 | not measured / 0.6 |
| Sorted by Impact | 3.9 / 2.8 | not measured / 2.6 |
| Site map | 2.8 / 0.8 | not measured / 0.8 |
| RSS | 2.4 / 0.5 | not measured / 0.5 |
| Search, a word | 2.6 / 0.4 | not measured / 0.4 |

- With 180 pages the page takes 29 ms, before 31 ms.

## What takes the time that is left, and which indexes would help?
- Sorted by Impact: the sum over every page, 1.65 s on MariaDB and 1.7 s on MySQL. Neither index is built.
- `visitor_content_hourly` (stat_date, page_id, views): the sum 0.46 / 0.57 s, the page 1.5 / 1.4 s. Built in 5 s / 4 s.
- `page` (seo_analysis_current, page_timestamp), for the pages with a stale SEO score every opening looks for: 0.21 s to 0.007 on MariaDB, 0.28 to 0.024 on MySQL. Built in under 0.5 s.
- With stale scores the opening still recalculates up to 200 pages for at most 3 s, by design.

## Tests?
- `tests/page_list_traffic_test.php`: which reads name the visits, the Impact printed against the Impact sorted by, a page once in the RSS view.

Related: docs/memory/ui/page-list-paging.md, docs/memory/ui/product-list-large-shop.md, docs/memory/ui/contacts-list-large-site.md

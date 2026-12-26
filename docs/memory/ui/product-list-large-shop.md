---
name: product-list-large-shop
description: The Products list on a shop with a million orders or 50,000 products: visits behind Impact read for the batch, one read for the filter counts, figures, indexes that would help
module: product_list
---

## Why was the Products screen slow on a shop with very many orders?
- Not because of the orders: the list reads no order line. Beside the menu's To ship count (`commerce/to-ship-count-speed.md`) the time went to the Impact column's visits (`visitor_content_hourly`), which grow with a busy shop.
- `pg_seo_traffic_join()` was joined to every read of the list: the views of every product over 30 days, summed to print 100 rows. The servers walked its (item_type, item_id) index and read each of 1.5 M rows from another place of the table: 21 s on MariaDB. MySQL built the sum a second time for the row count: 81 s.

## How are the visits read now?
- The rows of a batch ask for their own products: `pg_product_list_impacts()`, with `pg_seo_traffic_views()` and `pg_seo_impact_value()`.
- Only a list sorted by Impact sums every product. The join is one of `pg_product_list_joins()`, the `joins` of the list table driver (`contacts-list-large-site.md`), so the SQL that does not name it never reads it: not the count, not the rows of the batch.
- The join says `CONCAT(item_type) = 'product'` so the servers read the table through and not by that index: 0.6 to 1 s for 20 to 40 s, the same sums.
- A new column that shows a figure from another table does the same: read it in `pg_product_list_rows()` for the ids of the batch, and join it only for a sort.

## What else is read once?
- The filter menu's counts: one SELECT with a `COUNT(CASE WHEN … THEN 1 END)` a view (`pg_product_list_counts_sql()`). Sixteen queries each read a 261 MB product table: 5.2 s on MariaDB, now 1.3 s; 3.0 s on MySQL, now 0.9 s.
- The No zone pill reads the zones of the batch alone (`pg_product_no_zone_where($ids)`): 0.23 s, now 0.02 s with 50,000 products.

## What did it change?
- Seconds of the page without the To ship count; 1.00 M orders, 1.7 M lines, 1.5 M hourly visit rows, 128 MB buffer pool; before and after.

| | MariaDB 10.11, 5,000 products | MariaDB, 50,000 | MySQL 8.4, 5,000 | MySQL, 50,000 |
|---|---|---|---|---|
| First page | 21.3 / 0.8 | 31.6 / 3.1 | 80.9 / 0.7 | 78.5 / 1.6 |
| Next page | 21.4 / 0.9 | 22.1 / 0.8 | 30.9 / 0.7 | 29.0 / 0.5 |
| Search, a word | 21.2 / 0.7 | 22.7 / 1.5 | 56.1 / 0.7 | 54.4 / 0.8 |
| Sorted by Impact | 21.4 / 1.4 | 24.3 / 2.1 | 43.4 / 1.4 | 43.6 / 1.5 |
| Out of stock | 21.7 / 0.6 | 31.7 / 3.0 | 37.2 / 0.5 | 30.3 / 2.0 |

- With 100 products and 100 orders the page takes 37 ms, before 39 ms.

## What takes the time that is left, and which two indexes would help?
- Neither is built; both are for after the release.
- `visitor_content_hourly` (item_type, item_id, stat_date, views) REPLACES `idx_item` (item_type, item_id), never beside it. On 1,500,000 rows the visits of the 100 rows drawn: MariaDB 0.8 s, with it 0.01 s; MySQL 0.84 s, with it 0.04 s. Built in 2 s on MariaDB, 3 s on MySQL. Tried with `idx_item` still there; dropping it was not measured.
- `products` (seo_analysis_current, timestamp), for the products with a stale SEO score. On 50,027 rows: MariaDB 0.84 s, with it 0.01 s; MySQL 0.27 s, with it 0.03 s. Its build time was not measured.

## Tests?
- `tests/product_list_traffic_test.php`: which reads name the visits, and the Impact printed against the Impact sorted by.

Related: docs/memory/ui/product-list-paging.md, docs/memory/ui/contacts-list-large-site.md, docs/memory/visitors/seo-impact-window-days.md

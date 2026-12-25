---
name: products-images-xref-columns
description: products_images_xref has only product and file_name; the order of a product's pictures (product screen, Pictures card) is the order of its rows: one reader, no ORDER BY, no join; when that order holds
module: ecommerce
---

## Which columns does products_images_xref have?
- Only `product` (INT) and `file_name` (VARCHAR 255), created in `upgrade_to_2020_1_1()` (`includes/migrations/legacy.php`). No `id`, no sort column.
- `ORDER BY id` is a failed query; `pg_db_run()` logs it and stops the request with "Query failed.".

## In which order are a product's pictures read?
- The main picture is `products.image_name`; the rest are the table's rows, unordered, as the product screen reads them, so they come back in the order written. `pg_product_images_write()` (`includes/fn/product_parts.php`) deletes and re-inserts them in the list's order.
- Read them with `pg_product_more_images()` (`includes/fn/ecommerce.php`): one query for a list of products, product id => file names, empty names left out. What only some pictures pass (a public folder, a file still there) is asked in a second query by name and filtered in PHP.
- Never `ORDER BY file_name`: designed product pages, the lists of pictures, the `?rss=true` feeds and the JSON-LD did, so dragging a picture on the Pictures card changed nothing there (#19338).

## Does the order hold without ORDER BY?
- Yes on InnoDB: the table has no key, so InnoDB keeps its rows by a hidden row number that only grows, and a read of the table alone goes through them in that order. Do not add a key to it: a read through one gives another order.
- Tried on MySQL 8.0.46 and MariaDB 10.11: 1,500 products, 4,000 saves in between, names changed in place; one product, an `IN` list, after `ANALYZE`, `OPTIMIZE` and a copy of the table: no product out of order.
- Not in a join: with `files` read first, 144 of 200 products came out of order. The server picks which table is read first.
- Not on MyISAM: a new row takes a deleted one's place (134 of 200). Upgraded sites are on InnoDB since 2026.4.8 but for a table over the limits ([[table-engines-and-row-size]]); there every reader gives the order the product screen shows.

## What did ORDER BY id break?
- `ws_pr_record()` (`includes/workspace/product_reach.php`) read the pictures with `ORDER BY id`, so every Workspace product change proposal stopped with a query error. Since the PR for #16868 it reads them with `pg_product_more_images()`.

## What guards it?
- `tests/workspace_product_reach_pictures_test.php`: the install schema's columns, `ws_pr_record()` using the shared reader, and every `ORDER BY` on the table in `pinegrap/` naming a column the table has.
- `tests/product_pictures_shop_order_test.php`: no read of the table is sorted, and the pages, lists, feeds and JSON-LD use the shared reader.

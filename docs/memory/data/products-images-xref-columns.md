---
name: products-images-xref-columns
description: products_images_xref: id, product, file_name, sort_order, alt; a product's pictures are read by sort_order, then id; one reader, one writer, no join; the order before the update
module: ecommerce
---

## Which columns does products_images_xref have?
- `id` (primary key), `product`, `file_name`, `sort_order`, `alt`, and the key `idx_product_sort` (`product`, `sort_order`). `product` and `file_name` are from `upgrade_to_2020_1_1()` (`includes/migrations/legacy.php`), the rest from 2026.11.0: `commerce/product-pictures-order-alt.md`.
- A site whose files are newer than its schema has the first two alone: name the others only behind `pg_product_pictures_ready()` (`pg_schema_has('products_images_xref', 'sort_order')`), or the query fails and the request stops with "Query failed.".

## In which order are a product's pictures read?
- The main picture is `products.image_name`; the rest are the rows by `sort_order, id`. A picture from before the column has 0 and its `id` says its place.
- Read them with `pg_product_more_images()` (`includes/fn/ecommerce.php`): one query for a list of products, product id => file names, empty names left out. What only some pictures pass (a public folder, a file still there) is asked in a second query by name and filtered in PHP.
- Never `ORDER BY file_name`, never in a join: designed product pages, the lists of pictures, the `?rss=true` feeds and the JSON-LD did, so dragging a picture on the Pictures card changed nothing there (#19338).

## And before the update?
- The rows come back in the order written: InnoDB keeps a table without a key by a hidden row number that only grows (tried on MySQL 8.0.46 and MariaDB 10.11 with 4,000 saves in between). Not on MyISAM, where a new row takes a deleted one's place; every reader gives the same order there too.

## What guards it?
- `tests/product_pictures_write_test.php`: no other file writes the rows or reads their names. `tests/product_pictures_shop_order_test.php`: the pages, lists, feeds and JSON-LD give the stored order. `tests/workspace_product_reach_pictures_test.php`: `ws_pr_record()` uses the shared reader (its own `ORDER BY id` stopped every Workspace product change before #16868).

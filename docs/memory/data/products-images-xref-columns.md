---
name: products-images-xref-columns
description: products_images_xref has only product and file_name; how a product's further pictures are read, in which order, and the ORDER BY id failure it caused
module: ecommerce
---

## Which columns does products_images_xref have?
- Only `product` (INT) and `file_name` (VARCHAR 255), created in `upgrade_to_2020_1_1()` (`includes/migrations/legacy.php`). No `id`, no sort column.
- `ORDER BY id` is a failed query; `pg_db_run()` logs it and stops the request with "Query failed.".

## In which order are a product's pictures read?
- The main picture is `products.image_name`; the rest are the table's rows, unordered, as the product screen reads them, so they come back in the order written. `pg_product_images_write()` (`includes/fn/product_parts.php`) deletes and re-inserts them in the list's order.
- Read them with `pg_product_more_images()` (`includes/fn/ecommerce.php`): one query for a list of products, product id => file names, empty names left out.

## What did ORDER BY id break?
- `ws_pr_record()` (`includes/workspace/product_reach.php`) read the pictures with `ORDER BY id`, so every Workspace product change proposal stopped with a query error. Since the PR for #16868 it reads them with `pg_product_more_images()`.

## What guards it?
- `tests/workspace_product_reach_pictures_test.php`: the install schema's columns, `ws_pr_record()` using the shared reader, and every `ORDER BY` on the table in `pinegrap/` naming a column the table has.

---
name: product-own-picture
description: A product on sale without a picture of its own is said, never refused (AP4): what counts as a picture, the one condition, where the line stands, the products list's view "On Sale Without a Picture"
module: product_own_picture
---

## What is a picture of its own?
- The main picture (`products.image_name`) or a row of the gallery (`products_images_xref`) that is no placeholder: a file of the folder "Product placeholders" (`product-placeholder-picture.md`). A placeholder as the main picture with a real one in the gallery is a picture.
- Not the product group's: the cart, the order, a list of products and the feeds draw the product's alone. A variant is not told for nothing, as a new variant without pictures gets copies of its set's (`pg_catalog_variant_set_create()`).
- An attribute and its options have no pictures.
- A name whose file was deleted is no picture, an address on another site is one (`product-picture-deleted.md`).

## Which function answers?
- `pg_product_no_picture_sql()` (`includes/fn/product_own_picture.php`) is the one condition on `products`. The list's view reads it with `enabled = '1'`; `pg_products_picture_missing($ids)` reads it for some products (the SEO check too) and says `none` or `gone`.
- `pg_product_pictures_missing($names)` answers the same for pictures a product is about to get. The test holds both to one table of cases.
- The tiles are a subquery too, `pg_product_placeholder_names_sql()`; pictures sent out of the shop leave them out by `pg_product_pictures_given()`.

## What does it cost?
- The subqueries name nothing of the outer row, so each table is read once and hashed; a correlated EXISTS would read the gallery again for every product. Do not rewrite it as one.
- The files are joined by their indexed name; `IN (every file's name)` took three times as long.
- Measured on MariaDB 10.11 (50,000 products, 90,000 gallery rows, 65,000 files): 0.5 s for the count, 0.2 s for a page of 100, 0.5 s for 500 products by id, 1.5 s for the nightly SEO look. The condition before it, which did not look at the files, took 0.7 to 0.9 s on the same machine.

## Where is it said?
- Edit Product: a warning over the form each time it opens, with "Add a picture" down to the Pictures card (`#pg_pb_sec_images`).
- The screen a save of Edit or Create Product lands on, beside its notice; a new variant set in one line with the count, and so does Modify Selected on the products list.
- The Workspace's record drawer, over a product's fields, so also right after a quick create; under the "On sale" tick of the drawer's new mode and of the `/create product` card while it is ticked.
- A change card that puts a product on sale, while it waits: in a channel, on a task and in Pinegrap AI's talk. The change's own pictures count in place of the product's.
- A bulk card that puts products on sale: one line, how many of how many, with the way to the list.
- A product off sale, or in the Recycle Bin, is never told.

## Why is it not the card's `warning`?
- `warning` makes Apply ask first (a refund, a deletion). The line is `picture` (text, url, link; `includes/workspace/product_picture_line.php`), drawn beside it and asked by nobody.

## What is the list's view?
- "On Sale Without a Picture" (`no_picture_products`, `pg_product_list_filters()`), with the columns of All Products. Its condition is the view's, so paging, sorting, search, export and bulk actions follow it.

## What is left out?
- The Catalog Manager's bulk edit puts products on sale without the line.

## Tests?
- `tests/product_own_picture_test.php`.

Related: docs/memory/workspace/product-placeholder-picture.md, docs/memory/ui/product-list-stock-views.md, docs/memory/workspace/workspace-quick-create.md

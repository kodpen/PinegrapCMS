---
name: product-pictures-order-alt
description: A product's pictures: the one writer and the ordered reader of products_images_xref, the order and alt text columns, what copies, the API and the Workspace keep, what is left for the shop
module: product_pictures_write
---

## Who writes a product's pictures?
- `pg_product_images_write($id, $images, $exec, $moved, $alts)` in `includes/fn/product_pictures_write.php`, and nobody else (`tests/product_pictures_write_test.php` reads every file for it): both product screens, both duplicates (`pg_product_images_copy()`), the API, the Workspace, a fetched picture and Import Products (`pg_products_import_picture_first()`).
- `$images`: the whole list, the main picture first. `$moved`: old name => new name, for an address that became a file. `$alts`: name => new text; a picture it does not name keeps its text.
- Call it BEFORE a product row is written with another `image_name`: the stored text of the main picture is found by the name beside it.
- It also keeps the pictures of a view's options ([[edit-product-attribute-kinds]]). A renamed file is renamed in place (`pg_file_rename_catalog_statements()`), so its text stays.

## Who reads them?
- `pg_product_more_images($ids)` (`ecommerce.php`): product id => names without the main one, `ORDER BY product, sort_order, id`. `pg_product_images_stored($id)`: one product's list with the main one first, '' when it has none.
- `pg_product_image_alts($ids)`: product id => `pg_product_picture_key()` (the name in lower case) => text, those with one alone; one query for a page of products.

## Which columns are there? (owner's yes: `workflow/decisions-made-schema-116.md`)
- `products_images_xref`: `id` (primary key), `sort_order` (1, 2, … as written), `alt`, key `idx_product_sort`; `products.image_alt` for the main picture. `pg_product_pictures_ready()` asks for `sort_order`, which the step adds last of the columns.
- A picture from before the step keeps `sort_order` 0 and is read by its `id`.
- The step adds `id` with `ALGORITHM=COPY`: MySQL 8.0's own way builds the table from several threads and numbered 9 to 22 of 25,000 products in another order; a copy none (measured on 100,000 rows, MariaDB 10.11 and MySQL 8.0.46, InnoDB and MyISAM; the step takes under 1.5 s) (confirmed 1, 2026-12-26).

## Where is the text typed?
- The Pictures card, a tile's menu, "Alt text": `pgPicsMenu.text()` (`pg_pics_menu.js`), kept as it is typed. On a product's card alone (`data-pg-alts`): a product group's picture and a contact's photo have no such column.
- A tile whose text changed posts `picture_alts[]` (JSON: name, alt), so another person's change of the others stays (`setAlt()` in `product_builder.js`, `pg_pb_picture_alts_posted()`). It goes with the tile: moved, taken off, put back by Undo, handed on by "Replace…".
- Create Product with variants: each variant takes the text by the picture's name (`image_alts` of `pg_catalog_variant_set_create()`). A picture brought to one variant alone gets its text on that variant's Edit Product.

## What do the API and the Workspace do?
- A product has `image_details` beside `images`: `url`, `alt`, `position` from 1. `POST /products/{id}/image-details` writes the texts; a route of its own, as the create and update tools have no room left (`api/mcp-tool-budget.md`).
- `images` sent back changes no text. A Workspace change keeps the texts it took off as `alts_was` on its `images` item; the Undo hands them over as `__alts_back`. No change kind writes a text yet (`ai_parity_writes.php`: owed).

## What is left for the second half?
- The text wherever the address goes out: the galleries, a list's cards, the designed and the classic product page, feeds, `pg_product_jsonld_images()`, `designer/feed-pictures.md`: read `pg_product_image_alts()` once a page. An empty text leaves what the page prints now.
- Translations: an owner type for the texts (`includes/translate/content.php`).

Related: docs/memory/commerce/edit-product-attribute-kinds.md, docs/memory/ui/picture-tiles-card.md, docs/memory/data/products-images-xref-columns.md

---
name: import-woocommerce
description: WooCommerce products CSV import (2026.11.0, #6206): reader, item shape, variable products as variant sets, categories as groups, the product writer and its undo
module: importers
---

## Where is it?
- Reader `includes/import/woocommerce.php`, writer `includes/import/write_product.php` (kind `product`, shared with the Shopify reader). Tests: `tests/import_woocommerce_test.php` on `tests/fixtures/import/woocommerce.csv`. Framework: `import-framework.md`.

## How is the file read?
- `pg_import_woocommerce_open()` reads the header (lower case, any language: `import-woocommerce-headings.md`; BOM dropped, separator by `pg_csv_read_separator()`) and makes one pass: for every variable parent its keys (`id:<ID>` and the SKU in lower case) and, for every parent reference, the byte offsets of its variation rows. Variations may stand anywhere; the cursor holds the offsets.
- `_next()` gives one item per product: a variation of a parent in the file is read with it and passed over; one whose parent is missing is an item that fails ("Its parent product … is not in the file"). Grouped and external products are items the writer skips. Type flags: `import-woocommerce-type-and-sale.md`.
- Key `woo:product:<ID>`, else `woo:sku:<sku>`, else `woo:line:<n>`.

## Which cells go where?
- SKU → `products.name` (empty: `woo-<ID>`; a variation: parent SKU + `-<ID>`), Name → `short_description`, Description → `full_description`, Short description → `details` (both through `pg_sanitize_rich_text()` staff and the editor's input prep), Tags → `keywords`, Published `1` → enabled, the weight and size columns → pounds and inches by the unit in their heading (`import-measures.md`).
- Prices through `pg_products_import_price_cents()`: a sale price is the price and a higher regular price the compare-at price on its days; a cell that is not an amount fails the product, or leaves that variation out with a note. A variation without its own price takes the parent's.
- Tax, gift cards, shipping, brand, barcode, search texts: `import-product-kinds.md`.
- Stock: a `Stock` figure tracks it (negative is 0); empty with `In stock?` 0 tracks 0; otherwise untracked.
- Categories (`A > B, C`, `\,` a comma in a name) → browse groups found by name (short description or name) under their parent, else made with `pg_catalog_group_create()`, starting at the mapped `product_group` (else the top). A simple product is filed in each category's last group (none: the mapped group). Without a price it comes in switched off and the report says so: the old shop shows such a product and does not sell it, here it would be ordered for 0.

## How is a variable product written?
- Variations whose SKU another product holds are left out with a note; one left becomes a simple product named as its parent. One with an empty ("any") value becomes several variants: `import-woocommerce-any-value.md`.
- Attributes and options found by name / label, made when missing; `pg_catalog_variant_set_create()` with own prices (`price_manual`), base the lowest, parent = one category's group (else the mapped one): `import-set-one-category.md`, `price_source` import. A variation that was not published is switched off after.
- The framework lists the first product; the writer adds `import_items` rows for the others (their own keys).

## What does it not do?
- No `product.created` announcement and no SEO rescore, as the product CSV import: the nightly job scores them. Pictures only once `includes/import/media.php` is there (`pg_import_media_fetch()`, images only); without it the made item carries a note.

## How is it undone?
- `pg_import_unwrite_product()`: `pg_catalog_bin_product()` (Recycle Bin, with the undo's mark: `import-undone-products.md`), then each of its groups that holds no live product or group is binned when it is a variant set, or a group the import's person made (`user`, `timestamp` ≥ the import's start), walking up to the parents. Groups have no `import_items` kind, so this is how a category made on the way goes.

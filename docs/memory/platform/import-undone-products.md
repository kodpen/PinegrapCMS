---
name: import-undone-products
description: Content import: products of an undone import lie in the Recycle Bin and give their SKU, barcode and address to the same item of the next import; a product a person deleted keeps them and is named
module: importers
---

## What does Undo do with products?
- They go to the Recycle Bin, not away: orders, reviews and stock history hang on the product's id. The Undo card, its question and the undone import's page say so, with the number of products (`binned` in the `report` column).
- A product that is part of a bundle stays on sale (`pg_catalog_bin_product()` refuses it): the report lists it as Kept.

## Can the same file be imported again after Undo?
- Yes. The undo marks its Recycle Bin records (`recycle_bin.item_data` = `{"import_undone":<import id>}`, `pg_import_undone_mark()`). A product with that mark does not count as a holder of its SKU (`pg_import_product_holder()`), in the check and in the run, for every source that uses the product writer and for each variation of a set.
- Before the new product is written the old one is renamed (`pg_import_undone_release()`): SKU and address get `-undone-<id>`, and a barcode the new item brings is taken off it. A product group the undo binned gives its name and address the same way (`pg_import_undone_group_release()`).
- The old product stays in the Recycle Bin with its orders and history. Restored, it comes back under the SKU with the suffix and without its pictures, which the undo deletes unless something else shows them (`import-file-links.md`). The report counts how many gave way.
- It is matched by the SKU alone, so a WooCommerce product undone and then brought from Shopify is made too.
- Why not taken out of the bin and written over: an update path for groups, pictures, options and prices would be a second product writer, and what somebody changed on the product before the undo would be lost.

## And a product a person deleted?
- It keeps its SKU and is not brought back; the skipped line and the check say that it is in the Recycle Bin. Restoring a product and deleting it by hand makes a new bin record without the mark, so it is a person's from then on.
- Products undone before this change have no mark and count as a person's.

- Symptom before (#21064): after an undo the same file made nothing, "Product 76 holds this SKU already." for each item, with no word of the bin.

Tests: `tests/import_undone_products_test.php`.

Related: docs/memory/platform/import-skipped-rows.md, docs/memory/platform/import-woocommerce.md

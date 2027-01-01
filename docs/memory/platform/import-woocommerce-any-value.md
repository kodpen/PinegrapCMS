---
name: import-woocommerce-any-value
description: WooCommerce import: a variation with an empty attribute ("Any size") becomes one variant for each value the parent lists; which row wins, codes and source keys, limit, stock
module: importers
---

## What does a variation with an empty attribute become?
- One variant for each value its parent lists for that attribute, every combination when several are empty (`pg_import_woocommerce_variants()`, PR #24309). Price, compare-at price, pictures, weight and sizes are the row's; its name is the product's with the values ("V-Neck Shirt - Red, Large").
- An attribute one variation has and another has not counts as empty on the other. One the parent lists no value for: the row is left out and the attribute is named.
- Symptom before: such a row was left out ("does not name a value for every attribute"), so a product whose variations all leave the size empty, as in WooCommerce's own sample file, was not imported.

## Which row has a combination two rows stand for?
- The one that names more values, then the first in the file (architect, 2027-01-01). A row with nothing left is named in the report. WooCommerce itself takes the first by its menu order.
- A row that names every value and is left out for its price keeps its combination: it is not sold at the price of an "any" row.
- Values and attribute names are compared case aside and written as the parent writes them; `\,` is a comma.

## How is each variant known again?
- SKU: the row's with the values it left empty (`vneck-red-Large`, blanks and commas as `-`). One taken in the product or over 100 characters ends in six characters told from the values.
- Source key: the row's with a hash of the options. A row that names every value keeps its own SKU and key.
- A later file with the empty size filled in: inside 30 days the product is skipped by its own key; after that by `opened_skus`, the SKUs the row would have had, with the same name (`pg_import_product_variant_holder()`).

## How many variants may a product get?
- 250 (`PG_IMPORT_VARIANTS_MAX`), as many as `POST /product-groups/variant-sets` takes. An "any" row that would pass it is left out whole and named; rows that name every value are never counted out.

## What becomes of the row's stock and barcode?
- One count above 0 for several variants is written on none: no stock here is shared by variants, and on each it would multiply the shop's stock. They come in not tracked; the report names each such row with its count and says they can be ordered without a limit until counted. It follows the reader's precedent for a stock shared through the parent (`pg_import_woocommerce_notes()`): one case, one answer. 0 is 0 on each; a row with one variant left keeps its count.
- One barcode for several variants is not kept and is named.

Tests: `test_import_woocommerce_any_value*` in `tests/import_woocommerce_test.php`.

Related: docs/memory/platform/import-woocommerce.md, docs/memory/platform/import-woocommerce-stock.md

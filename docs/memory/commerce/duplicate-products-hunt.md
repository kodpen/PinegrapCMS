---
name: duplicate-products-hunt
description: Bug hunt of bulk Duplicate Products (2026-12-18): copy address from its own description, code free of barcodes, a set member copy leaves the set on a clash
module: ecommerce
---

## What was fixed?
- The copy's address name was made from the original's short description, so "Gömlek Mavi" copied from "Gömlek Kırmızı" was reached at `Gomlek_Kirmizi[1]`. It is now made by `pg_duplicate_products_address_source()` from the copy's own description, else its code, else the original's id.
- The copy's code was checked against product codes only (`get_unique_name()`). In a store using the EAN as the SKU the swapped last digit could give another product's barcode, an overlap every other screen refuses (`barcode-product-code-overlap.md`). The copy now takes the next `[n]` while `pg_product_name_holder()` finds a holder.
- A copy of a variant set member kept the set link with the original's combination (no option chosen) or one another member holds: the storefront picker could not tell the two apart. `pg_duplicate_products_leaves_set()` (pure) drops the copy's link to a `display_type = 'select'` group unless its combination is full and its own on the set's attributes (#17016); attribute options and browsable groups stay. Chosen option giving a new combination: the copy stays a member.

## How does this compare with Edit Product > Duplicate?
- There the copy always leaves the set (decision #6524, `decisions-made-product-26.md`): it has no option field, so its combination is always the original's. The bulk screen's Product Attribute field can give a copy a combination of its own, so only a clash makes it leave.

## Tests?
- `tests/product_duplicate_bulk_description_test.php` (address source, set check), `tests/product_duplicate_bulk_name_test.php` (barcode loop pinned). Not run against a database.

## What read clean?
- CSRF (`validate_token_field()` before any copy), the e-commerce gate, the binned and unknown ids, the attribute option looked up before anything is written, the letter cut by characters, price and stock copied as stored integers, gallery, zones, form fields and choices, market prices, bundles, price history, the `product.created` announcement. Barcodes (`product_barcodes`), reviews and orders are not copied.

## What was left?
- A chosen option whose attribute the original does not have is ignored: the copy gets no such attribute. Whether it should be added is a behaviour question.
- The stock count is copied as in Edit Product > Duplicate. The barcode is not (`duplicate-product-copy-parts.md`).
- The options card's columns (`md:col-3`, `col-12`, `md:col-6`) differ from `ui/duplicate-products-options.md` (`md:col-4` each); no screen check was run in this hunt.

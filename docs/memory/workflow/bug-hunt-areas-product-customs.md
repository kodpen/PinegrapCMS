---
name: bug-hunt-areas-product-customs
description: Bug hunt of product customs data (2026-12-06, #13867): what was read, the charged-currency fault fixed in carrier label customs, what read clean
module: product_customs
---

## What was the area, and what was read?
- Read (2026-12-06): `includes/fn/product_customs.php`, the label line and order queries and `pg_shipment_label_shipment()` in `includes/fn/shipment_labels.php`, the customs parts of `includes/shipping/shippo.php` and `sendcloud.php`, the customs block's check in `pg_label_settings_decide()`.
- Also: the product screen's fields, save and check (`product_builder.php`), a variant set's shared columns (`pg_catalog_variant_set_product()`), the copy (`duplicate_product()`, `duplicate_products.php`), import and export, Modify Selected, the products API.

## What was fixed?
- A marketplace order kept in the currency it was charged in (`orders.charged_currency`) went to the label service with the base currency: its line prices, stored in the charged currency, were declared as base money (100 USD as 100 TRY). The label's order query now reads `charged_currency` and the shipment takes it before the base currency. Test: `tests/shipment_labels_test.php`.

## What read clean?
- The parsers: HS code digits and dots up to 16, trimmed, a letter or space refused; country from the ISO list, retired AN/CS still read.
- The line builder: the product's valid value first, the shop default second, a refusal naming the product, never a guessed code; unit price rounded from minor units; weight from pounds; weightless lines share the parcel's remainder.
- Shippo totals per line (/100 of the hundredths every currency is stored in, zero-decimal ones included) and Sendcloud's per-unit values, dots removed, 12-digit limit.
- Variants: a new set's every row takes the posted customs pair; a copy keeps it; the screen refuses a bad value before writing.
- A bundle is declared as one line with its own code and origin: a retail set is classified as one article, so this is no fault.

Related: docs/memory/commerce/product-customs-fields.md, docs/memory/commerce/carrier-label-customs.md, docs/memory/workflow/bug-hunt.md

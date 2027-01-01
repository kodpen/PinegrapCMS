---
name: import-prices-and-tax
description: Shop import: no export says whether its prices hold their tax; what the check says by the shop's setting "Prices include tax" before the import starts
module: importers
---

## Are the prices of an old shop with or without tax?
- No file says it (WooCommerce keeps it in its settings). The import takes them as they stand.
- The check, under "What the file holds", says how this shop reads them (`pg_import_price_tax_sentence()`): with "Prices include tax" off the tax is added at the checkout, so prices that held it would be paid with tax twice; with it on the customer pays the price in the file. Nothing is said while Tax is off, or when no product is new.
- No conversion is offered: the rate a price holds is the old shop's and differs by product.

Tests: `tests/imported_shop_following_months_test.php`.

Related: docs/memory/commerce/prices-with-tax-switch.md, docs/memory/platform/import-woocommerce.md

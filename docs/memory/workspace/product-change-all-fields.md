---
name: product-change-all-fields
description: A product change by Pinegrap AI or Claude takes barcode, HS code, country of origin, pre-order date, gives tickets, bundle, stock by location and shelf, and the shipping, quantity and tax class fields
module: product_parts
---

## Which fields did the product kind gain, and who checks them?
- The fields POST and PATCH /products take and the `product` kind of `ws_change_types()` lacked: barcode, HS code, country of origin, pre-order date, gives tickets, a bundle with its items and pricing, stock by location with its shelf, shipping points, container, preparation time, default quantity, selection type and rate class.
- One reader for both ways: the card asks `api_product_fields_read()` (`includes/api/product_fields.php`), which checks without writing; the card keeps no second list of rules.

Related: docs/memory/api/api-product-fields.md, docs/memory/workspace/workspace-product-reach-change.md

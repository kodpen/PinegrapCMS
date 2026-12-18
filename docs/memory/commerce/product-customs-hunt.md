---
name: product-customs-hunt
description: Bug hunt of a product's customs data (products.hs_code, origin_country, 2026-12-18): Modify Selected, copies, import/export, Site API, label customs lines; what was fixed, read clean, left
module: product_customs
---

## What was the area?
- `includes/fn/product_customs.php` and where the two columns flow: Products › Modify Selected (`edit_products.php`, its template), Duplicate Products and `duplicate_product()`, Import Products and Export Products, the Site API products resource, the customs lines of carrier labels (`includes/fn/shipment_labels.php`, Shippo, Sendcloud). The product screen (`product_builder.php`) was left to its own hunt.

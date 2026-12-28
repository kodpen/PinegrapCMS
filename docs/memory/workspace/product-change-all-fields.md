---
name: product-change-all-fields
description: A product change by Pinegrap AI or Claude takes barcode, content, HS code, origin, pre-order date, gives tickets, bundle, stock by location, shelf, shipping, quantity and tax class fields
module: product_parts
---

## Which fields did the product kind gain, and who checks them?
- The fields POST and PATCH /products take and the `product` kind of `ws_change_types()` lacked (#19867): `barcode`, `hs_code`, `origin_country`, `preorder_date`, `gives_tickets`, `bundle`, `bundle_pricing`, `bundle_discount_bp`, `bundle_items`, `stock_by_location`, `shelf`, the two weight points, `container_required`, `preparation_time`, `default_quantity`, `selection_type`, `tax_class`. A new product takes them too.
- Their functions are `ws_pf_*` in `includes/workspace/product_reach_fields.php`. `ws_pf_check()` asks the route's own readers: `api_product_fields_read()` (`includes/api/product_fields.php`) and `api_products_customs_read()`, `_tickets_read()`, `_preorder_read()`, `_barcode_read()`, `_bundle_read()` (`resources/products.php`). They check without writing and answer `refused`; the `_param` twin beside each ends a request and is never called from a card. The card keeps no second list of rules.
- A field whose column the site's database lacks is taken out by `ws_pf_not_ready()`.

## In what shape?
- `content`: one text, "250 g", for both columns (`commerce/product-content-doors.md`).
- `stock_by_location`: an object location id => units; `shelf`: the same with a shelf, or one text for a shop without locations (the default location where there are some). Only the locations named change, and only those are compared when the card is applied, so a sale elsewhere does not make it stale (`ws_pf_now()`).
- `bundle_items`: the whole list of {product_id, quantity}. `origin_country`: a two-letter code; the card shows the country's name.
- A barcode, an HS code and a VAT exemption code are marked `'whole'` in their row (fifth item): one past its column is refused, while a common text is cut.

## What is refused, and what waits for a person?
- A barcode is added, never replaced or taken off; stock by location beside Inventory Tracking; a bundle's own tracking or stock; a price on a bundle priced as a sum (`ws_pf_bundle_refusal()`, which reads the bundle as the change leaves it, so "off, price 700" in one card is taken).
- Barcode, pre-order date, stock by location, the four bundle fields, selection type, rate class and gives tickets are tier 3 (`change-tier-fields.md`): never applied at once, no Undo. The others go back.
- A pre-order date set aside while units are on hand still shows and can be cleared: the card reads the stored date, the API object only a running one.

## In what order is it written?
- `ws_change_write_product()`: the columns, `ws_pf_write()` (barcode, pre-order, bundle, shelf), `pg_bundle_refresh()`, stock tracking, then `ws_pf_write_stock()`. With the refresh first, a price given together with "The price of this product" was overwritten by the old sum, and a bundle switched off untracked stayed tracked.

## Where are they left out?
- The record drawer, quick create, a flow's conditions (locations, shelves and bundle items), a job's `product_new`.

## What guards it?
- tests/workspace_product_all_fields_test.php, tests/workspace_bundle_change_test.php, tests/api_product_bundle_test.php, tests/api_product_customs_test.php.

Related: docs/memory/api/api-product-fields.md, docs/memory/workspace/workspace-product-reach-change.md

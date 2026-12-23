---
name: assistant-actions-steps-products
description: Plan assistant-actions, steps AA9-AA13: shipping zones on a product made by the API or an assistant, the product fields each side lacks, sale settings, a variant product in one proposal
---

## AA9 (S): a product made by the API or an assistant can be shipped
- First act: on a sandbox, make a shippable product with `POST /products`, put it in a cart with an address, and write in the PR what the checkout says.
- A new product with no `zone_ids` gets every shipping zone, as the Add Product screen ticks them (`pg_pb_save_zones()`); the variant set route and both Workspace writers too.
- `zone_ids` becomes a field of the route and of the `product` kind. Red test first.

## AA10 (M): the product fields the API lacks
- `POST` and `PATCH /products` gain: extra shipping cost, backorder, the out-of-stock message, minimum and maximum quantity, reward points, the order receipt message, custom fields 1-4, market prices, the page address, the rate class, shipping points, container and preparation time, default quantity, selection type, the VAT exemption code.
- The stock tracking switch is declared (`api_products_update()` reads `inventory`, the schema does not name it).
- Each is saved by the function the screen's save calls (`pg_pb_common_from_post()` and its family), never by the table. MCP gets them as the route does.

## AA11 (M): the product fields Pinegrap AI lacks
- The `product` kind gains: barcode, HS code, country of origin, pre-order date, stock by location and shelf, a bundle with its items and pricing, "gives tickets", and what AA10 added that the kind lacks.
- A row of a bulk create takes options, the compare-at price, market prices and the address.
- A product added to a variant set by `group_ids` is checked against the set.
- The job kind `product_new` (`assist_record_new.php`) keeps the fields it drops today: enabled, stock tracking, backorder, notes.

## AA12 (M): a product's sale settings, for both
- Subscription fields, a gift card product, the order form and submit form, the e-mail after the order, the contact group, the required product, the commission rate.
- Left out, with a `left_out` row: private access and membership (they give access, the owner's line is "not about security") and the image code block (raw code).

## AA13 (L): a variant product in one proposal
- `variant_set` create, kind and `POST /product-groups/variant-sets`: an axis is given by name with its options; an attribute or option that does not exist is made with the set and shown on the card; the group by name, made when missing.
- Shared fields the set lacks: tax rate, compare-at price, weight and size, free shipping, MPN, details, notes, Google category, page title and description, pictures. A variant: barcode, its own pictures, compare-at price.
- The card draws the variants as a table (options, SKU, price, stock) under "Compare"; Pinegrap AI's 100 rows and the route's 250 stay.
- Later changes: a variant added or removed, an option added to an axis (`variant_set` update and a route); a group's picture (`images` on `product_group`, both sides).
- `ws_ai_variant_attributes_guide()` stops saying attributes cannot be made.
- Two PRs if past 1,000 lines: the whole set first, later changes second, with `variant_set` in `ws_bulk_create_types()` (twenty variant products as one card).

## What do the five share?
- `workspace/assistant-reach-census-product.md` names the function that saves each part; read it first. A field's name is the screen's English label in the card.
- Both ways in one step: a field given to the kind is given to the route, and the other way round, or the step names the one that does.
- Tests beside `tests/api_variant_set_rows_test.php` and `tests/catalog_variant_set_test.php`; `php tools/check_api_schema.php` after any route.

Related: docs/memory/plans/assistant-actions.md, docs/memory/workspace/assistant-reach-census-product.md

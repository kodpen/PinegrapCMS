---
name: product-shipping-zones-default
description: Which shipping zones a new product or variant gets when its maker names none (every zone, pg_pb_new_product_zone_ids()), zone_ids on POST and PATCH /products, and how products in no zone are found
---

## Which zones does a new product get when nobody names them?
- Every shipping zone the store has, as Add Product ticks them all. The rule is `pg_pb_new_product_zone_ids()` (`product_builder.php`): null means every zone, a list means that list, an empty list means none.
- `pg_pb_create_product()` asks it for `relations['zone_ids']`, so a caller that leaves the key out gets every zone: `POST /products`, a supplier feed's draft, the shop import. A caller that wants no zone passes an empty list.
- A maker of a variant set passes `pg_pb_new_product_zone_ids()` in `zone_ids` itself: `pg_catalog_variant_set_product()` reads a missing key as an empty list. `POST /product-groups/variant-sets`, the shop import and a supplier feed's set do.
- A product marked not shippable gets them too, as the screen posts the ticked zones whatever its Shippable switch says; switched to shippable later, it can be shipped. So does one made while the store's Shipping switch is off, where the screen draws no zones and stores none.
- The product screen always passes its Allowed Zones, so a person who unticks all of them still gets a product that ships nowhere.

## Why?
- A product in no zone ships nowhere, and it blocks the whole recipient: checkout offers no method for a cart that holds it. Products made by the API or an import had no zone, and nobody was told.

## How does an API caller name them?
- `zone_ids` on `POST` and `PATCH /products`, and in the product every route answers. An empty list: no zone. Left out of an update: nothing changes. An id that is no zone is refused by its number before anything is written (`api_products_zone_ids()`, `pg_pb_unknown_zone_id()`).

## How does a store owner find a product in no zone?
- Products, the Shippable list: its Allowed Zones column is empty. No filter or mark tells it; Products › Modify Selected sets the zones of many at once. Products made without a zone before this rule keep none.

Related: docs/memory/commerce/catalog-variant-set-writer.md, docs/memory/commerce/shipping-forced-methods.md

---
name: product-shipping-zones-default
description: Which shipping zones a new product gets when its maker names none (every zone, in pg_pb_create_product()), and zone_ids on POST/PATCH /products and the Workspace product change
---

## Which zones does a new product get when nobody names them?
- Every shipping zone the store has, as Add Product ticks them all. The rule stands in `pg_pb_create_product()` (`product_builder.php`): `relations['zone_ids']` absent or null means every zone (`pg_pb_new_product_zone_ids()`), a list means that list, an empty list means none.
- So every door follows it without its own code: `POST /products`, `POST /product-groups/variant-sets`, the Workspace `product` and `variant_set` changes, a supplier feed's drafts, the shop import. A caller that wants no zone passes an empty list, never leaves the key out.
- A product marked not shippable gets them too, as the screen posts the ticked zones whatever its Shippable switch says; switched to shippable later, it can be shipped.
- The product screen always passes its Allowed Zones, so a person who unticks all of them still gets a product that ships nowhere.

## Why?
- A product in no zone ships nowhere, and it blocks the whole recipient: checkout offers no method for a cart that holds it. Products made by the API, an import or an assistant had no zone, and nobody was told.

## How is it named by a caller?
- `zone_ids` on `POST` and `PATCH /products`, in the product the route answers, and on the Workspace `product` change (Allowed Zones). An empty list: no zone. Left out of an update: nothing changes. An unknown id is refused by name before anything is written.

Related: docs/memory/commerce/catalog-variant-set-writer.md, docs/memory/commerce/shipping-forced-methods.md

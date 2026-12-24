---
name: product-list-no-zone
description: Products list: the No zone pill on a shippable product with no allowed zone, the view "Shippable Without a Zone", the one sentence of a store with no shipping zone at all
module: product_list
---

## How does a store owner find a product that ships nowhere?
- Architect (2026-12-23, `workflow/decisions-made-product-324.md`): the products list marks it; no stored product is repaired.
- An amber `No zone` pill on a line of its own under the product's code (the ID column, the head of the phone card too), in every view, as the shipping methods list has it (`shipping-method-no-zone-and-fee-help.md`).
- The view "Shippable Without a Zone" (`no_zone_products`) finds them all. Its description names the way out: select them, Modify Selected, choose the zones.
- Only while the store's Shipping switch is on, and only for a shippable product, on sale or not. A link to a zone that is gone is no zone.

## Why does it matter?
- `validate_product_for_destination()` refuses a product with no zone at every address, before any shipping method is looked at, so the methods that are forced when lines share no zone (`commerce/shipping-forced-methods.md`) never help it. One such line blocks the whole recipient.

## What does a store with no zone at all see?
- No pill: every shippable product would carry it. One warning over the list says that nothing can be shipped, with "Create a zone" (`pg_product_list_store_no_zone_html()`).
- That is the whole repair: the first zone made is given to every shippable product without one (`pg_store_zone_first_products_sql()`).

## Which function answers?
- `pg_product_no_zone_where()` (`includes/fn/product_list.php`) is the one condition on `products`: the view, its count, export and bulk actions read it. The rows of a page ask it once (`pg_product_list_no_zone_ids()`).
- A quick edit of Shippable, Allowed Zones or Disallowed Zones draws the ID cell again (`pg_product_list_edit_answer()`, called by `view_products.php`), read without the view's condition: the edit may just have taken the product out of the view.
- The view shows Allowed Zones beside Shippable. An Excel export writes the bare product code, without the pill's words.
- The API and the assistant's product list have no filter for these products; `zone_ids` in each product's answer tells them.

Test: `tests/product_list_no_zone_test.php`. Related: docs/memory/commerce/product-shipping-zones-default.md, docs/memory/ui/product-list-paging.md

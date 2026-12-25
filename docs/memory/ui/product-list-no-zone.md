---
name: product-list-no-zone
description: Products list: the No zone pill on a shippable product whose allowed zones match no address, the view "Shippable Without a Zone", the one sentence of a store with no shipping zone that has a country
module: product_list
---

## How does a store owner find a product that ships nowhere?
- Architect (2026-12-23, `workflow/decisions-made-product-324.md`): the products list marks it; no stored product is repaired.
- An amber `No zone` pill on a line of its own under the product's code (the ID column, the head of the phone card too), in every view, as the shipping methods list has it (`shipping-method-no-zone-and-fee-help.md`).
- The view "Shippable Without a Zone" (`no_zone_products`) finds them all. Its description names the way out: select them, Modify Selected, choose the zones.
- Only while the store's Shipping switch is on, and only for a shippable product, on sale or not.
- A zone counts when it lists a country that still exists: checkout finds an address's zones through their countries (`zone-no-country-and-fee-help.md`). A zone that is gone, one emptied of its countries and one with states alone count as none, so the pill can stand on a product whose Allowed Zones names one; its title says "A zone without a country counts as none."
- Symptom until 2026-12 (#20170): the only zone of a product was emptied, checkout refused it everywhere, and the list showed no pill.

## Why does it matter?
- `validate_product_for_destination()` refuses a product with no zone at every address, before any shipping method is looked at, so the methods that are forced when lines share no zone (`commerce/shipping-forced-methods.md`) never help it. One such line blocks the whole recipient.

## What does a store see whose zones match no address?
- No pill: every shippable product would carry it. One warning over the list says that nothing can be shipped, with "Create a zone" (`pg_product_list_store_no_zone_html()`).
- That is the whole repair: the first zone made is given to every shippable product without one (`pg_store_zone_first_products_sql()`).
- Zones there and none with a country: the warning says so and opens All Shipping Zones instead, as a second zone is given to no product.

## Which function answers?
- `pg_product_no_zone_where()` (`includes/fn/product_list.php`) is the one condition on `products`, over `pg_product_zones_reaching_sql()` (the zones that can match an address): the view, its count, export and bulk actions read it, and `no-zone-said-early.md` names who else does. 61 ms over 12,000 products in 3 zones, as before the countries were asked. The rows of a page ask it once (`pg_product_list_no_zone_ids()`).
- A quick edit of Shippable, Allowed Zones or Disallowed Zones draws the ID cell again (`pg_product_list_edit_answer()`, called by `view_products.php`), read without the view's condition: the edit may just have taken the product out of the view.
- The view shows Allowed Zones beside Shippable. An Excel export writes the bare product code, without the pill's words.
- `GET /products` and the assistant's `products_list` filter by it: `without_zone`.

Test: `tests/product_list_no_zone_test.php`. Related: docs/memory/commerce/product-shipping-zones-default.md, docs/memory/ui/product-list-paging.md

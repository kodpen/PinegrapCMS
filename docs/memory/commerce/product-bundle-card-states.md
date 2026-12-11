---
name: product-bundle-card-states
description: The Product screen's Bundle card: the empty-bundle notice, the discount field only under the summed price, a refused save kept on the screen with the refused product named (issue #15086)
module: bundles
---

## What does an empty bundle show?
- With the switch on and no contents, the card shows "This bundle cannot be sold until a product is added to it." (`#pg_pb_bundle_empty`) in place of the contents table (`#pg_pb_bundle_table`, hidden). `pg_bundle_stock()` gives such a bundle tracked stock 0, so the shop cannot sell it.
- `assets/js/product_bundle.js` (`syncEmpty()`) swaps the two as rows are added and removed.
- Symptom before (#15086): a table header over no rows, its column heads shifted left, and nothing said the bundle was out of stock.

## When is "Discount on the Sum (%)" shown?
- Only while "Bundle Price" is "The sum of the products in it" (`#pg_pb_bundle_discount_col`, `syncDiscount()` on the select's change). `pg_bundle_price()` ignores the discount under a fixed price. A hidden field still posts its stored value, so nothing is lost by switching back and forth.

## What does a refused save do?
- `pg_pb_validate_product_post()` calls `pg_pb_refuse_bundle_post()`, which marks the liveform error `bundle` and opens `edit_product.php?id=…` again (keeping `send_to`); nothing is written. Before, it was an `output_error()` page with "Go back".
- `pg_pb_bundle_post_problem()` now returns the translated HTML message. For a refused component it reads `pg_bundle_items_refusal()` (`includes/fn/bundles.php`), which returns the reason and the component's row; the message is "<label>: <reason> Take it out of the bundle before saving.", the label from `pg_bundle_item_label()` (the same name the card's rows show).
- `pg_bundle_items_problem()` keeps its string answer for the API and `pg_bundle_items_save()`.
- Typed changes in other fields of that save are not kept: the screen redraws from the stored product. The card already warns above the table about a stored refused component before saving.

## Is this a kept screen?
- Yes, `product_builder.php` is kept (`ui/look-kept-screens.md`); the change waits for the owner to see its picture before it lands.

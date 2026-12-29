---
name: product-bundle-card-states
description: The Product screen's Bundle card: the empty-bundle notice, the discount field only under the summed price, a refused save's error page naming the refused product (issue #15086)
module: bundles
---

## What does an empty bundle show?
- With the switch on and no contents, the card shows "This bundle cannot be sold until a product is added to it." (`#pg_pb_bundle_empty`) in place of the contents table (`#pg_pb_bundle_table`, hidden). `pg_bundle_stock()` gives such a bundle tracked stock 0, so the shop cannot sell it.
- `assets/js/product_bundle.js` (`syncEmpty()`) swaps the two as rows are added and removed.
- Symptom before (#15086): a table header over no rows, its column heads shifted left, and nothing said the bundle was out of stock.

## When is "Discount on the Sum (%)" shown?
- Only while "Bundle Price" is "The sum of the products in it" (`#pg_pb_bundle_discount_col`, `syncDiscount()` on the select's change). `pg_bundle_price()` ignores the discount under a fixed price. A hidden field still posts its stored value, so nothing is lost by switching back and forth.

## What does a refused save do?
- `pg_pb_validate_product_post()` still stops on an `output_error()` page with "Go back", so the browser keeps every typed value; nothing is written.
- Contents the database refuses stay as they were and the saved product carries the warning "The bundle contents could not be saved." (`bundle_refused` of `pg_pb_update_product()`; #23443).
- `pg_pb_bundle_post_problem()` now returns the translated HTML message. For a refused component it reads `pg_bundle_items_refusal()` (`includes/fn/bundles.php`), which returns the reason and the component's row; the message is "<label>: <reason> Take it out of the bundle before saving.", the label from `pg_bundle_item_label()` (the same name the card's rows show).
- `pg_bundle_items_problem()` keeps its string answer for the API and `pg_bundle_items_save()`.
- Architect (2026-12-12, on #15131): a refused save must not lose the other typed fields. Redrawing the screen from the posted values was too large for the fix, so the error page stays and only names the product. A form error on the screen is possible later only with a redraw from posted values.

## Is this a kept screen?
- Yes, `product_builder.php` is kept (`ui/look-kept-screens.md`); the change waits for the owner to see its picture before it lands.

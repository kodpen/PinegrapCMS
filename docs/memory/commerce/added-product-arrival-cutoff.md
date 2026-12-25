---
name: added-product-arrival-cutoff
description: A product added to a recipient whose shipping step is done (from the cart or by an offer): how validate_order_item_for_arrival_date() decides whether the requested arrival date still holds
module: forms
---

## When is a requested arrival date checked again?
- When a product is added to a recipient that is already complete: from a catalog or product page, by an offer action that adds a product, or by the visitor claiming such an offer. `validate_order_item_for_arrival_date($order_item_id)` (`includes/fn/forms.php`) answers; `false` makes the recipient incomplete, so the visitor goes through its shipping step again.

## How does it decide?
- At once (`0000-00-00`): always valid.
- The method has a shipping cut-off on an offered arrival date of that day (`pg_arrival_date_cutoff()`): valid while the cut-off is ahead, refused from that moment on. Transit and preparation days are not counted.
- No such cut-off: the delivery date of `get_delivery_date()` must exist and not lie after the requested day. A method without transit days and a store delivery method take this same path. A pickup method does too, and its place must be open on the requested day (`pg_stock_pickup_closed_on()`, #19282).
- This is the rule of `get_shipping_methods()`, so a product is not accepted for a day the shipping method step would refuse.

## What did it fix?
- The cut-off was looked up by the arrival day alone and its time was not read: the cut-off of a disabled or ended arrival date, or one that had passed, made a day pass that the method could not reach (#18805).

Related: docs/memory/commerce/checkout-arrival-date-offered.md, docs/memory/commerce/delivery-date-error-answer.md

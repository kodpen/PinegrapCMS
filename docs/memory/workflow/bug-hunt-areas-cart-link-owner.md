---
name: bug-hunt-areas-cart-link-owner
description: Bug hunt of a shared cart link (?r=) and who takes the cart over (2026-12-09): billing details left for the opener in the designer widgets, the classic pages' missing restore; what read clean
module: cart_link_owner
---

## Which area was it?
- `includes/fn/cart_link_owner.php` (`pg_cart_link_owner()`, `pg_cart_link_take_over()`), the two places a link is opened (`retrieve_order()` on the classic cart / quote / express order pages, `_eo_restore_cart_from_reference_code()` in the designer cart and express order widgets) and `check_for_products_in_cart.php`.
- Cases read: the owner on another device, another signed-in user, a guest, a ghosting staff member, an order already placed, a contact with no user, a cart emptied since, quantities and prices.

## What was fixed?
- The designer widgets kept the builder's billing name, address, phone and e-mail on the row and prefilled them for the person who opened the link, who then sent them with their own order. Only `retrieve_order()` cleared them. Now both call `pg_cart_link_reset_billing()` over `pg_cart_link_reset_columns()` (`commerce/cart-link-order-owner.md`).
- A left-cart message's link opened on a classic cart or express order page recorded no restore: Recovered carts counted fewer carts as come back and the touch got no click. `retrieve_order()` now calls `pg_cart_recovery_restored()` as the widgets do (`commerce/cart-recovery-touches.md`).
- Tests: `tests/cart_link_owner_test.php`.

## What read clean?
- `pg_cart_link_owner()`: same account writes nothing, a signed-in opener takes the order, a guest clears it, a ghost moves nothing (as `initialize_order()`), a user with no contact compares as 0.
- A placed order: both entry points refuse anything but `status = 'incomplete'` (the widgets also a set `order_number`); the take-over and the reset only write an incomplete row.
- A cart emptied since opens as an empty cart; nothing is written beyond owner and billing.
- `check_for_products_in_cart()`: active lines only, offer-added lines left out, per recipient when one is given, the guest view empty. It counts quantities, no prices.

## What was left, and why?
- `check_upsell()` (`includes/fn/ecommerce.php`) asks for `required_quantity - upsell_trigger_quantity`; at 0 or below a cart holding none of the required products is not offered the up-sell, while `pg_offer_group_upsell_met()` treats such a need as met. Outside the area's files and a reading of the offer rule, not changed here.
- The builder's PO number and custom fields 1 and 2 stay on the row, as on the classic pages before this hunt.

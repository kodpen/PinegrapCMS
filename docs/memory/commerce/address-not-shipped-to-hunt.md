---
name: address-not-shipped-to-hunt
description: Bug hunt of a buyer whose address no shipping method covers (2026-12-23): checks on a finished recipient, the recipient asked next, the arrival date blamed, the designer cart's Checkout
module: cart_restored_shipping, checkout_next_recipient
---

## What stops an order the shop cannot ship?
- `ship_tos.complete` alone: `submit_order.php` and the payment returns refuse an order with an active recipient whose `complete` is 0. They do not look at the zones or the method again, so whatever puts a line into a finished recipient has to check it and clear the flag.

## What was fixed?
- The designer cart's "Move to cart" (`cart_action.php`, `submit_restore_saved`) only worked out the recipient's cost again. A product the shop does not ship to that address went into the finished recipient and the order was placed. `pg_cart_restored_shipping_check()` (`includes/fn/cart_restored_shipping.php`) checks the product's destination and the chosen method (`check_shipping_method()`); when either fails the recipient is incomplete and the cart names the product.
- After a recipient's method was saved, or its last item was removed on the Shipping Method step, only a later recipient was looked for. An earlier one without shipping was passed over, and the payment was then refused as incomplete. The Remove link also sent the buyer to a recipient holding only saved lines. Both ask `pg_checkout_next_recipient()` (`includes/fn/checkout_next_recipient.php`) now: the next one, else the first passed over.
- The designer cart's Checkout (`cart_action.php`) looked at nothing the shopper had chosen before: a product added since, or a method switched off or outside its rate service since, was ordered or refused only at the payment. `pg_cart_checkout_shipping_check()` checks every finished recipient, as the classic cart does (`shipping-rate-paths.md`).
- The designer cart with the classic address step as its next page opened it without `?ship_to_id=`, and the step refused ("delivery information can only be taken at checkout"). `pg_cart_checkout_url()` names the first recipient without shipping, else goes on to billing or the order preview; an express order page is left alone.
- After the last item was removed, a cart holding only saved lines went on to billing; it goes to the cart now.
- With a requested arrival date, the address step (`shipping_address_and_arrival.php`) refused an address nothing serves with "Please select a different Requested Arrival Date". It lets it through now: the Shipping Method step says what is wrong, marks the product and offers to remove it. The date is refused only when a method serves every product there.

## What read clean?
- The method step: a P.O. box lists only the methods that take one; a state or country outside every zone, or every method switched off, shows the site's message and no form, so nothing completes.
- The one-page checkout (`express_order.php`): each product and the method are checked on every submit, and a product that cannot go there is named.
- A product added to a finished recipient (`add_order_item()`) that cannot go to its address makes it incomplete.
- A live rate service that answers nothing: the method is not offered, and a recipient that had it is asked again.
- A shipped product beside one that is not shipped: only the first is asked an address.
- The seller's own order (`includes/local_sale.php`, the API's order create) is a counter sale with no shipping method.

## What was left?
- #18565: a product whose zone no method serves is carried by another line's method when that line comes first in the cart and its method has 0 base transit days (the forced method of `get_shipping_methods()` and `get_shipping_method.php`).

Test: `tests/address_not_shipped_to_test.php`. Related: docs/memory/commerce/shipping-method-step-hunt.md, docs/memory/commerce/cart-saved-line-return.md, docs/memory/commerce/shipping-rate-paths.md

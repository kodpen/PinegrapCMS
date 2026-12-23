---
name: cart-offer-code-refused
description: Special Offer Code box (classic cart, Express Order, designer cart): a mistyped or not running code is refused, the applied code and its discount stay (#9069)
---

## What happens when the shopper types a code that is refused?

In `shopping_cart.php` and `express_order.php` a typed code that is not
found, or whose offers do not run today, marks the box with "The … that you
entered (…) could not be found" / "is not available at this time" and sets
`$special_offer_code_refused`. Then:
- `orders.special_offer_code` is not written, so the code already applied
  and its discount stay;
- the stored code is read back and put in the box, so the shopper sees which
  code still applies;
- the affiliate check does not run for the refused code.

`express_order.php` does the same for a code sent with "Complete Order"
(`express-order-code-with-purchase.md`).

An emptied box still clears the order's code; a valid code whose offer's
requirements are not met is kept with a notice, as before.

## Why?

Until #9069 both handlers emptied `$special_offer_code` on a refusal and
fell through to `UPDATE orders SET special_offer_code = ''`, so a typo took
off a working code and its discount (₺1.799,60 on the hunt's cart), with only
the "not found" error on screen. The designer cart (`cart_action.php`) never
wrote an invalid code, and the classic handlers now match it.

## What does the designer cart do with a code whose offers do not run?

`cart_action.php` keeps a typed code only when `pg_special_offer_code_running()`
is true (the code resolves and one of its offers runs today). Otherwise it
marks the box "The coupon "…" is invalid or expired." and leaves the order's
code as it was.
A code sent with Checkout or Update is taken the same way
(`cart-widget-code-with-checkout.md`).

Before, it asked only `get_offer_code_for_special_offer_code()`, which finds a
disabled or expired offer's code too: the code replaced the applied one,
the cart said "Coupon "…" applied." with no discount, and the checkout then
stopped on "not available at this time". Test:
`tests/cart_offer_code_refused_test.php`.

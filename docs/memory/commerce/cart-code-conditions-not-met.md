---
name: cart-code-conditions-not-met
description: Designed cart: an offer code (Special Offer Code box) whose offer's conditions are not met is said to be valid, not "applied" (#18973); with Checkout it holds the cart once
module: cart_offer_code
---

## What does the designed cart say for a code that gives nothing yet?
- The classic cart's sentence: "The Special Offer Code that you entered (…) is valid, but the offer cannot be applied to your Shopping Cart until the requirements of the offer are met." The brackets hold the messages of the code's running offers, or the code when an offer has none.
- The code stays on the order, so its offer comes in by itself once the cart or the customer meets the conditions. Nothing is said again then.
- Before, `cart_action.php` said "Coupon "…" applied." for every code with a running offer, with no discount and the same total.

## When does a code count as applied?
- `pg_cart_offer_code_applies()`, asked after `apply_offers_to_cart()`: an offer of the code is on the cart (a line, a recipient's shipping, the order discount), or `validate_offer()` holds for one of them, for any recipient when the offer's scope is the recipient.
- The cart is asked first: a product discount lowers the subtotal, and the offer that gave it may no longer reach its own minimum in `validate_offer()`.
- A code whose conditions are met but which has nothing to discount yet (free shipping before the address) counts as applied, as in the classic cart. Another offer on the cart, one without a code, does not count.

## What happens with Checkout?
- A code typed and sent with Checkout whose conditions are not met keeps the customer on the cart once, with the sentence, as the classic cart does. The next Checkout goes on: the code is the order's by then, so it is not a changed one.
- An applied code goes on to the checkout with no notice.

## Which labels does the sentence use?
- `cart_action.php` does not know the widget's own labels (they are not posted), so it names the box "Special Offer Code" and the cart "Shopping Cart", the widget's defaults.

Test: `tests/cart_code_conditions_not_met_test.php`.

Related: docs/memory/commerce/cart-offer-code-refused.md, docs/memory/commerce/cart-widget-code-with-checkout.md

---
name: api-storefront-cart-unanswered-payment
description: A customer whose cart is closed by a payment nobody can ask about starts a new cart with POST /storefront/cart; what waiting_payments tells of the payment, and to whom (#24014, #24040)
module: order_under_payment, payment_unanswered
---

## Can the customer go on shopping over the API?
- Yes: `POST /storefront/cart` leaves the order that carries the mark (`commerce/payment-unanswered-mark.md`) and starts a new cart (201), as another visit does on the website. Before, every cart call answered 409 `cart_being_paid` until the staff had looked, which could take days.
- Only that route starts it. A read and a first line stay 409 while there is no new cart; so does every call with the token of a guest's marked cart.
- The marked order is only read: not its row, not its lines, not its payment lock.
- Who leaves an order, and when, is the website's rule: `pg_order_under_payment_left()` (`order_under_payment.php`), which the cart page's sentence asks too. In the first five minutes, and for a service that can be asked (Stripe, PayPal, iyzico, PayTR), the start stays 409.

## Which cart do the next calls open? (`includes/api/storefront_cart_waiting.php`)
- `pg_cart_saved_of_account()` as before; when that is a cart left to the store, the one the customer used since the charge was sent (`api_storefront_cart_since()`), one with a product first. An older cart is not taken up by itself: the website only offers it ("You have a saved cart").
- The visit that paid may still change the marked cart, which makes it the newest: the calls stay with the new one.
- A guest's cart sent beside the customer token joins as before when it has a product; an empty one gives way to the new cart.
- The staff take the mark off: two open carts remain, nothing is merged, and the website's own choice holds, the newest with a product. A new cart still empty gives way to the old one then.

## What do the answers tell?
- `waiting_payments[]` on every answer with a cart (`StorefrontCart`), empty as a rule: `message` (the website's sentence), `sent_at`, `amount`, `currency`, `lines[]` (`name`, `quantity`; none saved for later). Several payments may wait, the newest first.
- To the customer token of the order's own account alone. A guest and another account get an empty list, and 409 on the marked cart itself.
- No order id, no reference code (`api-storefront-cart.md`), no name of the service and none of its words.
- `amount` is `orders.total`, written with the mark; null for a charge marked before #24040. It was not worked out from the lines: the order discount is known to the session that paid alone, so the sum could be wrong.
- `currency` is the shop's base currency: none of these services is offered to an order in another (`commerce/market-payment-methods.md`).

Tests: `tests/api_storefront_cart_waiting_test.php`, `tests/payment_unanswered_charge_test.php`.

Related: docs/memory/api/api-storefront-cart.md, docs/memory/commerce/payment-unanswered-mark.md, docs/memory/commerce/cart-comes-back.md

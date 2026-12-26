---
name: paypal-express-current-token
description: PayPal Express Checkout takes money only for the token its order holds now: where the token is written, what the return compares, two tabs, no late notice, Clean Up's 30 days (#20845)
module: payment_current, payments
---

## Which token may pay an order?
- The order holds the token of the PayPal Express payment it was last sent away with (`orders.transaction_id`, `EC-…`), and only a return with that token takes money. The visit's own list of tokens stays as the second check (`paypal-express-return-query.md`).
- The rule is the drivers' (`payment-current-reference.md`); the old PayPal Express Checkout is no driver, so `submit_order.php` keeps it itself.

## Where is it written, asked and let go of?
- Written by `pg_payment_express_hold()` when `SetExpressCheckout` answers, under the payment lock, before the visitor leaves; the visit is noted as the one that started the payment.
- Asked twice, before `DoExpressCheckoutPayment`: `pg_payment_return_hold()` before the checkout writes anything, then `pg_payment_is_current()` on the row read under the lock.
- Let go of as any other payment (`pg_payment_let_go()`) when somebody opens the cart. At once, not after 35 minutes: the store cannot ask PayPal about a token, and no money is taken before the store asks for it.

## What does a refused return do?
- PayPal is asked for nothing. The cart leaves the visit and the cart page says that it was taken over or closed and that nothing was taken.
- The buyer's own older tab, while a later payment of the same visit is the current one: refused too, but the cart stays and the checkout page asks to try again. Before, either of two tabs could pay.

## A payment started before the update?
- The order holds no reference and never let go of one: its return is still taken.

## What about a late notice?
- There is no door for one: this old way gets no message from PayPal, only the visitor's return. None is built; a shop that wants messages uses the PayPal driver (`payment-driver-paypal-webhook.md`).

## What after Clean Up?
- It deletes the "let go" rows after 30 days. A notice or a return later than that finds none: it is handled as before the rule, by the reference the order holds and, when it holds none, as a payment it never wrote down.

## Does the token count as a payment under way elsewhere?
- Not in a base currency move (`pg_base_move_orders_paying_sql()` leaves `EC-%` out): the cart is converted as any other, its total changes and the return is refused. A cart with a driver's payment stays in the old base for the service's message.
- `pg_payment_earlier_driver()` answers '' for it: no service is asked.

## Tested?
- `tests/paypal_express_current_token_test.php` runs the return through the gate in a PHP process of its own, on an order in memory. PayPal was never called.

Related: docs/memory/commerce/payment-current-reference.md, docs/memory/commerce/paypal-express-return-query.md, docs/memory/commerce/order-under-payment.md

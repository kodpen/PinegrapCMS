---
name: pet-shop-hunt
description: Hunt of a pet shop's year (2026-12-25, #20673) - a renewal's recipient, recurring charges by the line sold; what read clean, what was left
module: subscription_renewal, subscription_address, order_view
---

## What was fixed?
- A renewal order's recipient was written with `ship_tos.complete` 0. The customer's printed invoice had no shipping address, the app's account order no shipment, and the orders API answered `complete: false`. Both writers set 1 now: `pg_subscription_renewal_recipient_sql()` and `pg_subscription_address_write_recipient()`.
- Receipts, My Account's order page, the plain-text receipt and the printed invoice asked today's product (`products.recurring`) which lines of a placed order recur. A bag sold once at the till, or before its product became a subscription, stood under Recurring Charges; with start days on the product the print put the paid line under "starts later" and its lines came to less than the subtotal.
- They ask the line now: `pg_order_line_recurring_sql($line)`, `order_items.recurring_payment_period` not empty. The checkout always writes a period on a line sold as recurring, the till never does. A new reader of a placed order uses it; a cart still asks the product.

## What read clean?
- A subscription beside collected animals in one cart: a renewal keeps the first order's method, place, form answers and uploaded file, takes its stock at that place and submits the product's form each time.
- A variant sold as a subscription that asks a form: the answers of its own line are copied, not those of the other lines.
- `orders.billing_complete` stays 0 on a renewal: only carts read it.
- Returns at the counter ask today's product on purpose: a shippable bag can be returned whatever its subscription flag says.
- The till applies no offers, so a free bag is given there by an agreed price; the line keeps that price in the reports.
- A disabled account: its subscription goes on being charged until it is cancelled, news of its orders is still sent, "come back" mails stop. Disabling asks first and names the subscription.

## What was left?
- Renewals written before the fix keep `complete` 0. Subscriptions are of the open version, so no released site holds any; no migration step was added.
- A cart of collected and shipped goods for one recipient is offered only Collect; nothing says that a second recipient would let the bag of food ship.
- Not in the product, so no fault: a period of five weeks, changing the size (#20546; one delivery is skipped: `subscriptions-skip.md`), an offer counting pieces over earlier orders, lots and best-before dates, a price per kilo on the site, opening hours as data, one step that stops every mail and the subscription of a customer.
- When form answers get another column, `pg_subscription_renewal_answers_sql()` must copy it.

Tests: `tests/subscriptions_renewal_keeps_test.php`, `tests/order_invoice_print_documents_test.php`.

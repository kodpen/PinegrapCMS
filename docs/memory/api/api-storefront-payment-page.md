---
name: api-storefront-payment-page
description: A storefront API order paid on PayPal's or iyzico's own page: the start, the shopper's return, why the address decides nothing, what is owed before it is offered
module: storefront_payment
---

## Is it offered to an application?
- No. `api_storefront_payment_services()` names no service, so the list leaves both out and the confirm answers 409 `payment_method_unavailable` ([[api-storefront-payment-services]]). Nothing a buyer or an application meets has changed.
- The PR that offers one adds its key (`paypal`, `pay_with_iyzico`) there, and declares in `api/storefront.php` the parameter `return_address`, the 202 answer with `next_action` and the empty `order_number`.
- Before that a person pays on the trial site in the service's test mode. iyzico's test mode has not been asked by anyone.

## How does the payment start?
- After every check of the confirm, `pg_storefront_payment_start()` calls the driver's `authorize()`, writes the payment and its total on the order (`orders.transaction_id`, `orders.total`) and gives the service's page. The API answers 202, `payment_status` `action_required`, `next_action` {`type` `redirect`, `url`}. No table and no visit is used.
- A payment the service gave no reference for is refused: it could not be asked about later.
- While it is open the cart is 409 `cart_being_paid`.

## Where does the shopper come back?
- `storefront_payment_return.php`, with the order, the application's `return_address` and an HMAC over both in the query. The address is kept nowhere else. It is base64url, because the firewall takes a whole URL in a query for an attack.
- `return_address` is checked at the start by [[api-storefront-return-hosts]] (422 otherwise). Without one the shopper sees the order's receipt or a plain page.
- A site without an encryption key of its own can sign nothing, so it starts no such payment.
- The way on is a 303, since iyzico sends the shopper with a POST. Nothing is added to the application's address: it asks the API what became of the cart.

## What decides that the order is paid?
- Only the service's answer about the payment in the order's row: order, sum and currency are held against the row by the driver. The address says which order to ask about, no more.
- PayPal takes money only when the site captures. iyzico takes it on its page, and a payment of another sum is given back by the driver.
- A second return asks nothing. Order lock: `pg_payment_order_lock()`.

## When is the cart open again?
- PayPal says the shopper cancelled or the capture was declined (`raw.untaken`, `pg_payment_paypal_untaken()`), and the return names the payment the order holds now: the order lets go of it and the stock hold ends. The return of an earlier payment ends no later one.
- iyzico says that no payment was made. An unclear answer keeps the wait and tells the staff.

## What is still missing before iyzico is offered?
- A shopper who paid on iyzico's page and never came back: nothing on the API's path completes that order, and iyzico sends no message for it. The cart stays 409.
- When the base currency is changed while the shopper is at PayPal, the sums differ and nothing is captured.
- The visit's ad conversion step does not run for these orders.

## What was tried?
- On a sandbox against a local stand-in for both services: paid, cancelled, declined, no answer, another sum, a changed address, no address of an application, a rehearsal, a late return of an earlier PayPal payment. Four returns at once left one order and one capture (confirmed 1, 2026-12-29).

## Tests?
- `tests/storefront_payment_test.php`, `tests/api_storefront_confirm_test.php`.

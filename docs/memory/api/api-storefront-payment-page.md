---
name: api-storefront-payment-page
description: A storefront API order paid on PayPal's or iyzico's own page: what its start sends, what its return asks and decides, what is owed before it is offered
module: storefront_payment
---

## Is it offered to an application?
- No. `api_storefront_payment_services()` (`api/storefront_pay.php`) names no service, so the list leaves both out and the confirm answers 409 `payment_method_unavailable` ([[api-storefront-payment-services]]). Nothing a buyer or an application meets has changed.
- The PR that offers one adds its key (`paypal`, `pay_with_iyzico`) there. `return_url`, the 202 and the 402 then stand in the schema by themselves (`api_storefront_pay_page_route()`).
- Before that a person pays on the trial site in the service's test mode. iyzico's test mode has not been asked by anyone.

## How does the payment start?
- By the start a card uses too, `pg_api_order_pay()` (`fn/api_order_payment.php`), after every check of the confirm. `pg_storefront_payment_request()` adds what the service's page needs beside the amount: sums, lines, delivery address, the connection's address.
- The payment stands in `orders.transaction_id`, its total in `orders.total`; no table and no visit is used. A payment the service gave no reference for is refused: it could not be asked about later.
- The confirm answers 202 `shopper_needed` with `next_action.url`; the service refusing to start is 402. No Idempotency-Key is asked for. While the payment is open the cart is 409 `cart_being_paid`.

## Where does the shopper come back?
- `payment_return.php`, the door of every payment of this API, with a signed address in `to`; PayPal adds `token`, iyzico sends a POST, and the way on is a 303. The door asks the driver the order's row names, `pg_storefront_payment_back()` for these two.

## What decides that the order is paid?
- Only the service's answer about the payment in the order's row: order, sum and currency are held against the row by the driver. The address says which order to ask about, no more.
- PayPal takes money only when the site captures, so the return waits up to 20 seconds for the order's lock. iyzico takes it on its page, and a payment of another sum is given back by the driver.
- A second return asks nothing.

## When is the cart open again?
- PayPal says the shopper cancelled or the capture was declined (`raw.untaken`, `pg_payment_paypal_untaken()`), and `token` names the payment the order holds now: the order lets go of it and the stock hold ends. The return of an earlier payment ends no later one.
- iyzico says that no payment was made. An unclear answer keeps the wait and tells the staff.

## Who completes an order whose shopper never comes back?
- At iyzico the general job asks for it ([[api-storefront-payment-unattended]]). At PayPal nothing was taken: only the return captures.

## The base currency was changed while the shopper was at PayPal?
- The move leaves a cart with a started payment in the old base (`charged_currency`), so its sum still matches and the return captures it.
- Until the move's job has reached that cart the currencies differ: the return captures nothing, says unclear, the cart stays 409. Opening the return address again after the move captures it. No named refusal is given for that gap.

## What is still missing before iyzico is offered?
- The visit's ad conversion step does not run for these orders.
- iyzico's test mode, tried by a person.

## Tests?
- `tests/storefront_payment_test.php`, `tests/api_storefront_confirm_test.php`.

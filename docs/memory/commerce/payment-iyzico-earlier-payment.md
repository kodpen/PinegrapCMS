---
name: payment-iyzico-earlier-payment
description: A buyer pays an order again after an iyzico payment nobody heard of: it is asked about first, then pays the order, is given back, withdrawn or still open; two tabs
module: payment_earlier, payments
---

## What happens when a buyer pays such an order again? (#19837, PR #19838)
- The order is asked about before anything new starts, whatever way it is paid now: card, Pay With Iyzico, another provider the shop has since, bank transfer. Before, the second payment was taken beside the first, and nobody was told.
- `submit_order.php` calls `pg_payment_earlier()` (`includes/fn/payment_earlier.php`); the service is told by the shape of `orders.transaction_id`, never by the gateway of now, and answers through its driver's `earlier` operation. Stripe and PayPal answer there too when another way is chosen now (`payment-lost-answers.md`).
- Total of now: it completes the order under the method that took it. Another total: cancelled, or refunded whole once iyzico refuses the cancel, then the new payment. Neither works: nothing new, "MANUAL REFUND REQUIRED" in the alert, and the buyer is asked to contact the store.
- Refused, expired, or given back at iyzico (its report says so): a new payment.
- iyzico does not say (no answer, 5xx, refused or missing keys): "do not pay again", the wait kept, one alert a day (`payment-unclear-alert.md`).

## What does the order keep?
- `orders.transaction_id` holds a mark until the payment is known: `iyzico-card-<conversation>-<basket>`, `iyzico-bank-…` (3-D Secure), `iyzico-page-<token>` (`pg_payment_iyzico_mark()`). It is written before a direct payment is sent; View Order shows it as the Transaction ID.
- `iyzipay_3ds_state` has a row for every iyzico payment, a page's under its token. `payment_id`: NULL never asked for, '' asked and unanswered, `closed` can no longer be taken.
- A known refusal or a made cancel takes the mark off, so the next try asks nothing.

## When is an answer this order's?
- Asked by the conversation id or token the store kept, nothing from the browser. Basket, currency and amount must be those it started with, else `unclear`: such a payment is neither taken nor given back.

## What of a payment still open?
- 3-D Secure: iyzico takes it only on the store's own request after the bank, so one never asked for is withdrawn by closing its row; a late return is refused.
- Pay With Iyzico: a page can be paid for 30 minutes and iyzico documents no way to withdraw it. The same way and total opens the same page again; anything else reads until when it is open (35 minutes from the start, `pg_payment_iyzico_open_seconds()`).
- A direct payment, or a 3-D Secure one asked for, that iyzico has no record of (5086, 5087) may be paid anew after the same 35 minutes.

## What of two tabs?
- `pg_payment_order_lock()`: one request at a time pays an order, up to 20 s of waiting; the second finds it complete and shows the receipt. `pg_payment_wait_change()` changes the mark only from what was read.

## What becomes of the first payment elsewhere?
- The unpaid transfer sweep, Refund, Cancel and "Payment Received" act on placed orders only, never on this one. The abandoned cart mail still goes out; paying from it settles the first payment.

## What is not covered?
- A form's fee and a booking's deposit: iyzico is not offered there.
- PayTR: a second payment of a completed order is `unknown_order`, no alert (`payment-driver-paytr-attempts.md`).
- No real iyzico: what a page's token answers before it is paid is not documented.

## Tests?
- `tests/payment_earlier_test.php`.

Related: commerce/payment-iyzico-lost-answers.md, commerce/payment-provider-of-order.md, commerce/payment-iyzico-threeds-return.md

---
name: payment-asked-before-close
description: A payment that was started is always asked about before its order is closed: which doors ask (checkout, form fee, deposit, deletion), PayTR's status inquiry, what staff read when nobody knows
module: payment_earlier, payments
---

## What is the rule?
- A payment that was started is always asked about before its order is closed. One function asks, `pg_payment_earlier()` (`includes/fn/payment_earlier.php`); a new door calls it before it completes or removes an open order.
- Taken for the total of now: completes the order. Another total: given back, then the order goes on. Cannot be given back, or the service does not say: nothing new is charged and one alert.

## Which doors ask?
- The checkout, whatever the order comes to and however it is paid: nothing left to pay, bank transfer, another provider, a subscription that starts later (`submit_order.php`).
- A form's fee and a booking's deposit, before "pay on arrival", a transfer or another provider (`pg_form_payment_earlier()`).
- Deleting an open order: View Order, All Orders, My Account (`pg_payment_earlier_before_delete()`).
- Nobody can cancel an open order or set it complete (`pg_order_status_move()`), in the panel, the API or the Workspace. Cancelling a placed order voids or flags its own payment (`order-cancel-overview.md`). A counter sale has no online payment.

- On the order preview the shipping is checked again once the answer is "unpaid" (`order-preview-shipping-asked-again.md`).

## What do staff see when they delete an open order?
- Its payment was taken: the order is completed and not deleted, "it is now order …".
- The service does not say, or the money could not be given back: the order is deleted, a warning on All Orders names the payment and where to check it, and one alert is raised. A service that did not answer is not asked again for the other selected orders.

## What does PayTR answer? (`pg_payment_paytr_earlier_with()`)
- Its status inquiry (`odeme/durum-sorgu`): a payment that was taken, or `err_no` 004, no successful payment under that number: a new one may start. Any other answer is "does not say". An account PayTR refuses the inquiry for gets one alert a day that says so, not one an order.
- A PayTR page cannot be withdrawn, so one paid later is told by PayTR's message (`payment-no-payment-unheard.md`).

## What of Stripe and PayPal?
- Only "no such payment" (404) means there is nothing to settle; refused keys (401) say nothing. A refund or cancel that fails stops the new payment (`pg_payment_earlier_kept()`). Before, the new charge went on beside it.

## What when a provider can no longer be asked, its keys gone or refused?
- A payment the buyer really began keeps the order open: nothing new is charged and one alert. That is every Stripe id on an open order (kept once the card was confirmed), every PayTR number and every iyzico mark.
- PayPal keeps its order's id from the moment the buyer was sent to approve it. The store alone takes the money, so without a Site Log line of an unanswered return the order goes on, with a log line (`pg_payment_paypal_earlier_unasked()`).

## Tests?
- `tests/payment_asked_before_close_test.php`, `tests/payment_earlier_test.php`; a sandbox with a stand-in for PayTR. No real service.

Related: commerce/payment-iyzico-earlier-payment.md, commerce/payment-lost-answers.md, commerce/payment-no-payment-unheard.md

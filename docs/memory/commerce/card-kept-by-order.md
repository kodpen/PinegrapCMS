---
name: card-kept-by-order
description: What an order keeps of its card while a payment gateway is chosen, whether or not anything was charged, and where a saved card's digits come from when Stripe's message completes the order
module: ecommerce, order_completion
---

## What does an order keep of its card?
- With a payment gateway chosen, whatever the order charges: the last four digits, the card's type and its expiry, in the order and everywhere it is read.
- One rule: `pg_card_number_kept($card_number, $gateway)` (`includes/fn/ecommerce.php`), asked by `submit_order.php` with the Payment Gateway setting, not with the payment's result. The security code is never stored.
- With no gateway the shop charges by hand: `card-data-manual-processing.md`.
- The contact has no card column. The card as a renewal charges it is the sealed `card_ref` of the subscription (`subscriptions.md`).

## What is said when the card is needed again?
- A subscription nothing will renew: `order-receipt-membership-and-renewal.md`.
- An older gateway made no recurring profile: the log line and the mail to the shop end with "The order keeps only the last four digits of the card, so please ask the customer for the card." (`subscriptions-no-renewal-after-charge.md`).

## Which orders charge nothing at the checkout?
- A subscription that starts later, or one whose first amount a gift card, store credit or an offer took to 0. The card is asked for, as the order has a recurring line.
- An order with nothing to pay and no recurring line asks for no card and keeps none.

## Where do the digits come from when Stripe's message completes the order?
- `payment_intent.succeeded` names the payment method by its id alone. Once the message is found to complete the order, the callback reads the payment once (operation `paid_details`, `GET /v1/payment_intents/{id}` with the method expanded, given up after 8 seconds) and the order gets the card's type, last four digits and expiry, as on the visitor's return. Before #23703 such an order and its receipt named no card.
- The read is made in `pg_payment_callback_receive()` under the order's lock, not in `notify()`: a message refused, ignored, a renewal's, repeated or for a completed order asks nothing.
- Amount, order and transaction id stay the message's (`pg_payment_notify_add_details()`); a method the message names itself (BLIK) keeps its name.
- A read that fails completes the order all the same, without the card; the Site Log has "The card of payment … could not be read from Stripe (…). The order is completed without it."
- `setup_intent.succeeded` names the payment method by its id alone. `notify()` reads it once (`GET /v1/payment_methods/{id}`, given up after 8 seconds: `pg_payment_stripe_saved_card_details()`).
- `pg_order_payment_card_digits()` writes the masked number and the expiry on a card order that keeps none; the subscription row and the receipt take the same four digits.
- A read that fails leaves the card saved and the order completed: the order, the receipt and the row show no digits, and the Site Log has "The card was saved, but its last four digits could not be read from Stripe (…)". The callback logs a driver's lines after the first only when its message completed the order.
- Link gives no digits: the order keeps "Link" as the card's type, and nothing is logged.

## Tested?
- `tests/card_data_test.php`, `tests/order_completion_test.php`, `tests/payment_stripe_save_card_test.php`, `tests/payment_stripe_webhook_test.php`; on a sandbox with stand-ins for Stripe and iyzico, never the real services.

Related: docs/memory/commerce/subscriptions-save-card-checkout.md, docs/memory/commerce/card-data-manual-processing.md

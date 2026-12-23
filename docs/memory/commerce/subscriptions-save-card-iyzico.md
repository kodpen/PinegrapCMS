---
name: subscriptions-save-card-iyzico
description: iyzico saves a card without a payment (order total 0 with a subscription): save_card on /cardstorage/card, the customer's known cardUserKey, refusals, what never leaves the driver
module: subscriptions
---

## How does iyzico save a card for an order that charges nothing today?
- `pg_payment_iyzico_save_card($order, $payment)` (`includes/payments/iyzico.php`) sends the typed card to `POST /cardstorage/card` and answers `saved` with `card_ref` (`<cardUserKey>|<cardToken>`) and `card_last4`. No amount, no CVC, no 3-D Secure, no redirect. The contract: `subscriptions-save-card.md`.
- `$payment` needs `card_number`, `expiration_month`, `expiration_year`, as for `authorize()`; the name and e-mail come from the order.
- Only while "Stored-card renewals allowed by iyzico" is on. Off: a plain failure, nothing is sent. `pg_payment_can('iyzico', 'save_card')` is true in both cases, so a caller asks `pg_payment_recurring_mode()` too.
- iyzico has no `prepare()`: its form is the checkout's own card fields, the same for an amount of 0.

## Which iyzico customer gets the card?
- A signed-in customer with an iyzico subscription: `pg_payment_iyzico_known_user_key()` opens the `card_ref` of their latest rows, and `cardUserKey` is sent in place of the e-mail.
- Everybody else is a new iyzico customer, by e-mail. An order without an account never looks one up: a typed e-mail address must not lead to somebody's card wallet.
- Error 3005 (`cardUserKey` not found: removed at iyzico, or the key of the other mode) is asked once more with the e-mail. No other refusal is sent twice.

## What does a shared wallet change for the renewals?
- `charge_renewal()` follows a replaced card only when one card is left in the wallet (`subscriptions-iyzico.md`). A customer with two subscriptions in one wallet who replaces one card leaves two, so that renewal fails with "The stored card is no longer at the payment service." and takes the ladder.

## What does a failure say?
- iyzico's refusal: "Your card could not be saved (iyzico's reason). Please try again or use another card." No answer, an unreadable one or one without a token: the same sentence without a reason. Never `unclear`, as no money moved. One Site Log line gives the order, the code and the message.
- The typed number is cut out of iyzico's own words (`pg_payment_iyzico_without_card()`), also when written in groups: sentence, log and `raw` never hold it.

## Is the card checked with the bank?
- iyzico's documentation does not say so. A card that cannot be charged fails at the first renewal and takes the ladder (`subscriptions.md`).

## Tested?
- `tests/payment_iyzico_save_card_test.php` (stand-in HTTP client). No iyzico sandbox run.

Related: docs/memory/commerce/subscriptions-save-card.md, docs/memory/commerce/subscriptions-iyzico.md

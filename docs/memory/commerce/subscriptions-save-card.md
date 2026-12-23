---
name: subscriptions-save-card
description: Driver contract for a card saved without a payment (order total 0 with a subscription): operation save_card, status saved, the pure rule that answers pay, save_card or no_renewal
module: subscriptions
---

## What is the contract for a card saved without a payment?
- `save_card($order, $payment)`, optional, in `pg_payment_operations()` (`includes/payments/driver.php`). `$payment` is what `authorize()` gets. It charges and holds nothing. A driver has it once its own file defines `pg_payment_<key>_save_card()`; `driver.php` needs no change.
- Statuses: `saved` (the card is kept), `redirect` (the visitor confirms on a page; `state` is kept as for `authorize()`), or a failure, which is a failed payment: the order is not completed.
- `saved` needs a `card_ref`, else the answer becomes a plain failure (not `unclear`: no money moved). `card_last4` comes with it when the service gives it. Any other success (`paid`) is an answer that cannot be read.
- `complete()` may answer `saved` for a visitor back from `save_card()`'s page; `notify()` may too, naming the order. `authorize()` may not.
- `pg_payment_call()` refuses `saved` from `complete()` when the order totals something by then: a saved card is not a payment.
- `prepare()` with amount 0 is the form that only saves a card (Stripe's `setup` mode).

## Which orders save a card?
- `pg_subscription_checkout_card_step($lines, $recurring_mode, $can_save_card, $charged_today)` (`includes/fn/subscriptions.php`, pure):
  - `pay`: something is charged today; the payment keeps the card.
  - `''`: nothing is charged and no line is recurring and priced; nothing is asked.
  - `save_card`: nothing is charged, a priced recurring line, mode `store`, and the driver can save a card.
  - `no_renewal`: the same order on a driver that cannot.
- `$can_save_card` is `pg_payment_can($driver, 'save_card')`. The mode is asked beside it because iyzico defines its functions also while stored-card renewals are off.
- Ask it only for an order with a driver: a legacy gateway has none (`pg_payment_order_driver()` answers `''`) and keeps its own recurring profiles, so `no_renewal` would be wrong there.

## What does the refusal of a later-start order do?
- `pg_subscription_checkout_starts_later_only()` refuses only on `no_renewal`. Its last argument `$can_save_card` is false when not given, so a checkout that does not ask for a saved card keeps refusing even after a driver defines `save_card`. The checkout that calls `save_card` passes it.

## What must the callers still do?
- `includes/payments/callback.php` does not complete an order on `saved`: such a message only raises the "order was not changed" alert until that is written with the first `notify()` that answers it.

## Tested?
- `tests/subscriptions_test.php`, `tests/payment_drivers_test.php`; no driver of the shop defines the operation, a test holds that every order goes as before without one.

Related: docs/memory/commerce/payment-drivers.md, docs/memory/commerce/subscriptions-later-start.md, docs/memory/commerce/subscriptions.md

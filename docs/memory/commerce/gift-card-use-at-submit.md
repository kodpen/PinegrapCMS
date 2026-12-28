---
name: gift-card-use-at-submit
description: The checkout's submit locks each gift card and each customer's store credit the order spends before it reads their balances, until the request ends (pg_order_gift_card_use_lock())
module: store_credit
---

## What does the submit lock?
- `submit_order()` calls `pg_order_gift_card_use_lock()` on the order's `applied_gift_cards` rows after a repeated card is dropped (`pg_gift_card_applied_repeats()`) and before the loop that reads each card's balance into `old_balance`.
- `pg_gift_card_use_lock_names()` (pure): `pg_gift_card_use_<id>` for each card of this system, `pg_store_credit_use_<user_id>` for each customer whose store credit (a card with a `user_id`) the order spends, sorted. A Givex card takes none: its balance is at the service.
- `GET_LOCK(name, 10)`, held until the request ends, so through the payment and `pg_order_complete()` (the redemption, `redeem-partly-spent-card.md`). A second checkout with the same card or the same customer's credit waits, then reads the balance the first one left.
- The storefront API's confirm takes the same locks before it reads the checkout (`api-storefront-confirm.md`).

## What if a lock is not got?
- Not got in ten seconds: the notice "Another order is using the same gift card or store credit right now. Please submit the order again in a moment." and the shopper is sent back before the payment; nothing is charged.
- On a payment's return (`pg_payment_is_return_mode()`) the submit waits for the lock as well but is never sent back: the payment may already be taken.

## What does it not cover?
- The lock ends with the request. A payment that completes on a later request (3-D Secure, a bank's page, a payment callback) locks again there and reads the balance again; the redemption then gives what the card holds (`redeem-partly-spent-card.md`), and what the cards left unpaid holds the order as awaiting payment (`gift-card-short-awaiting-payment.md`).
- Other writers of a card's balance (staff edits, the API, refunds) take no such lock; the move to another base currency does (`base-currency-move-balances.md`).
- On MySQL older than 5.7 a connection holds one named lock, so the last lock taken (a card, or later the offer lock of `offer-use-at-submit.md`) is the one held.

Test: `tests/gift_card_use_lock_test.php`. Related: `offer-use-at-submit.md`, `store-credit-checkout.md`, `redeem-partly-spent-card.md`

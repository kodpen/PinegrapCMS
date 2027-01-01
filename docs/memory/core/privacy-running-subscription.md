---
name: privacy-running-subscription
description: What the retention rules and another person's erasure leave alone while a subscription runs: its first order, its customer and the recipient its next order is sent to
module: subscription_first_orders, privacy_retention, privacy_gift_recipients
---

## Why is the first order of a subscription not like any other old order?
- Each renewal copies the buyer, the bill and the recipient of the first order (`commerce/subscriptions-renewal.md`), however old that is. Emptied, the card is charged and the order is one of "Deleted customer" with no address, no account and no customer.
- `includes/fn/subscription_first_orders.php` is the one place that is asked. Running: active, past due or paused (a resume charges it again), and a PayPal recurring profile that is on (#24243).

## What do the retention rules do?
- `orders` leaves the first order of a running subscription, `contacts` the customer of one: skip reason `subscription`, "Running subscription". Once it is cancelled or ended the next pass takes them.
- Before (#24197), with the orders rule on one year, a quarterly or yearly subscription lost its first order (a monthly one was held by its own orders of the last 60 days), and the contacts rule erased a customer whose yearly delivery was left out once, and ended the subscription without a word.

## What does the erasure of a recipient do?
- A recipient of somebody else's order that a running subscription began with cannot be ticked: "A running subscription sends here: the recipient is kept" (state `renews` of `pg_privacy_gift_state()`), delivered or not, and also when that order was cancelled and the subscription kept.
- Not when another address of the customer's address book is chosen for the subscription. So: choose another address or cancel the subscription, then erase.
- The erasure of the subscriber ends the subscription, as before (`data/personal-data-hunt.md`).

Tests: `tests/subscription_first_orders_test.php`.

Related: docs/memory/core/privacy-retention-rules.md, docs/memory/core/privacy-gift-recipients.md, docs/memory/commerce/subscriptions-delivery-address.md

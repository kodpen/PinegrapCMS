---
name: privacy-rule-order-alone
description: The orders retention rule looks at each order alone: its own return, refund, invoice, gift card, booking and what runs; the count beforehand asks 500 orders at once; speed
module: privacy_still_running, privacy_retention
---

## Does an open order keep the person's other orders?
- Architect (2027-01-01): no. Each order is kept by its own state; the passive contacts rule still keeps a person with an open order (#24282). Before, no old order of somebody who buys every two months was ever anonymised.

## What holds an order?
- `pg_privacy_order_facts()`: an open return or unanswered withdrawal, a refund pending, failed or by hand (a cancelled order's too), no invoice yet, a gift card sold with it that can still be spent, a booking made with it still ahead, a subscription that began with it, and `privacy-still-running.md`.
- Not asked any more: the buyer's other orders, balance, bookings and panel role. Only the order's fields are anonymised, never the person, as with the marketplace rules.

## How does the card show how many go at the first run?
- `pg_privacy_rule_orders_count()` goes through the orders 500 at a time for 5 seconds, not the first 200. `pg_privacy_orders_held()` asks a group and halves only one that holds something; the nightly pass asks the same function of one order.
- Measured with 100,000 contacts and 100,000 orders on a sandbox (MariaDB, PHP 8.6, 2027-01-01): 0.06 ms an order in the count (70,000 to 81,000 in 5 s), 4.3 ms to ask one alone, 7.1 ms with its anonymising; a passive contact 22.6 ms, 0.8 ms of it the consent.

Tests: `tests/privacy_still_running_test.php`.

Related: docs/memory/core/privacy-still-running.md, docs/memory/core/privacy-retention-rules.md

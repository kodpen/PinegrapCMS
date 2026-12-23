---
name: card-to-be-charged
description: An order whose card no gateway charged reads "Card to be charged", waits like an unpaid bank transfer until Payment Received; how older orders are told apart
module: ecommerce, order_list
---

## When does an order read "Card to be charged"?
- `pg_order_card_uncharged($order)` (`includes/fn/card_charge.php`; SQL twin `pg_order_card_uncharged_sql()`): method Credit/Debit Card, no `transaction_id`, `paid_at` 0, `total` above 0, `type` online, placed since `pg_card_charge_since()`.
- That is a store taking cards with no payment gateway: the card is kept for staff to run by hand (`card-data-manual-processing.md`). Before, such an order read Paid and stood under To ship, though nobody had charged it.
- `pg_order_payment_not_arrived()` answers true for it, so it is under Awaiting payment and out of To ship like an unpaid transfer; Payment Received on the order screen (`pg_order_mark_paid()`) sets `paid_at` and ends it.

## What of the orders placed before?
- `paid_at` was never written for a card run by hand, so on an older order 0 means not known. They read as before and stay where they were.
- The first card order the checkout places uncharged writes the limit once: the `config_text` row `card_charge_since` (`pg_card_charge_open()`). An older order is never judged. No row: no order is judged. No schema change, no upgrade step, and a new store needs nothing.

## What if a gateway charged but named no transaction?
- The checkout writes `paid_at` when a gateway took the card, with or without an id (`pg_order_card_was_charged()`), so such an order is paid. Before, `paid_at` stayed 0 without an id.

## What is never "Card to be charged"?
- A pending Stripe or PayPal payment, an order with nothing to pay, cash on delivery, an order on the ERP account, a marketplace order, a counter sale.
- "Cancel unpaid bank transfer orders after N days" reads Offline Payment only and leaves it alone: it expects no transfer, and the delay is the store's.

Tests: `tests/card_to_be_charged_test.php`.

Related: docs/memory/commerce/order-nothing-to-pay-hunt.md, docs/memory/commerce/payment-stripe-later-result.md, docs/memory/ui/dashboard-ops-ship-paid-only.md, docs/memory/api/api-order-payment-state.md

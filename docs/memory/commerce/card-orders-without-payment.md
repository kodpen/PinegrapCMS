---
name: card-orders-without-payment
description: System Status and the daily maintenance scan name placed card orders that carry neither a card nor a payment: which orders count, what the line says, its cost
module: card_charge
---

## What does the "Card Orders" line say?
- "N card orders carry neither a card nor a payment" with the newest five order numbers, and a link to the newest one: the orders list cannot filter by a missing payment. No guess at the cause, no tile when there is none, not scored. The daily Maintenance scan lists it and tells it in its alert.

## Which orders count?
- `pg_card_orders_bare_sql()` (`includes/fn/card_charge.php`): Credit/Debit Card, complete or exported, `type` online, total above 0, and no card type, card number, `transaction_id`, `authorization_code` or `paid_at`.
- Out by those columns: marketplace orders and orders entered by the store (another type), bank transfer and paid at the door (another method), gift cards and store credit that covered all (total 0), a test payment (it has its id), an order whose card data was removed (its card type stays).
- An order is settled by Payment Received, by cancelling it, or by its payment id.

## What does it cost?
- One count in `get_system_status_checks()`, kept ten minutes with the rest: a full read of `orders` (no index fits), 32 ms on 100,000 orders in a sandbox. The five numbers are read only when the count is above 0.

## Tests?
- `tests/card_orders_bare_test.php`.

Related: commerce/card-to-be-charged.md, ui/settings-maintenance-scan.md

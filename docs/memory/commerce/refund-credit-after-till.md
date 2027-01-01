---
name: refund-credit-after-till
description: A cancelled order's refund as store credit leaves out the payment money a till paid back already ("Refund of the money" on the order card): how the part is found, what is written, who shows it
module: store_credit_refunds
---

## Can a cancelled order's money go back in cash and then again as store credit?
- No (PR #22969). `pg_credit_refund_cancel_owed($order, $owed)` takes off what payments out recorded for the order (`erp_cash_transactions.order_id`) gave back: 519.60 paid, 323.96 of it by gift card, 195.64 sent back from the till: 323.96 of store credit is given.
- Symptom: the whole 519.60 was offered and given, so the customer had the 195.64 twice. The "Refund of the money" step moves no `refunded_amount`, and the store credit did not look at the till.

## How is the part found?
- `pg_credit_refund_sent_part()`: the payments out, less the refunds the order counts as money (`refunded_amount` less its `credit` and `return_credit` rows), at most the payment money owed. A payment that only records a refund made before takes nothing off.
- ERP off: what it recorded before still counts (`order-cancel-erp-paid-back.md`). The cancel's plan reads the same part.

## What is written?
- `refunded_amount` grows by the payment money in full; an `order_refunds` row `refund` holds the part of the till, `credit` and `return_gift_card` the rest (`store-credit-refunds.md`).
- Nothing left to give: refused, "Mark the refund as processed instead."

## Who shows it?
- View Order's Refund Pending banner names the part paid back and its dialog the credit that is left; the figure beside "Refund Pending" stays what the order owes until the refund is recorded.
- `POST /orders/{id}/refund` (its dry run too) and the Workspace card "credit".

Tests: `tests/store_credit_refunds_test.php`. Related: `order-cancel-deposit-owed.md`, `refund-money-used-elsewhere.md`, `erp/erp-order-cancel-and-refund.md`

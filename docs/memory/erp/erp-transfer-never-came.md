---
name: erp-transfer-never-came
description: What an order says of a bank transfer that never came (Orders, View Order, My Account): "No payment received" after a cancel, nothing on an order placed before payments were recorded
module: transfer_payment_known
---

## What does an order cancelled before its bank transfer came say of its payment?
- "No payment received" (grey), never "Paid", on View Order's head and Payment card and in the Payment column and search of Orders: an order cancelled with `orders.paid_at` 0 took no money, so none has to go back (#18623, PR #18810). `pg_transfer_payment_never_came()`.
- The same for a payment its service left pending (`pg_order_payment_may_pend()`). One cancelled after its money came keeps "Paid" beside "Cancelled"; one put on the customer's account keeps "Put on account".

## Why does an old bank transfer order say nothing of its payment?
- `orders.paid_at` came with 2026.4.4 and no upgrade step filled it. On an Offline Payment order placed before the store's first recorded payment 0 means "not known": it is neither awaited nor called paid, and Payment Received is not offered (#18743, PR #18810).
- `pg_transfer_payment_unknown()` and `pg_transfer_payment_unknown_sql()` hold the rule. The limit is the cancel sweep's (docs/memory/erp/erp-transfer-cancel-limit.md), read once a request by `pg_transfer_payment_limit()`; there is no second one.
- While no limit is stored (the general job has not run yet), and on a row read without `order_date`, 0 still reads as not arrived.

## Who reads the rule?
- Through `pg_order_payment_not_arrived()`: View Order, Print Order, My Account, the Site API's `awaiting_payment`, a return's refund, the invoice picker. A query that feeds it has to select `order_date`.
- Through `pg_order_payment_waits_sql()`: the quick filters, the `awaiting_transfer` status filter, the Operations Desk's To ship, the pick waves, Pack.
- By themselves: the payment pill's search word, the paid step of My Account's timeline, `pg_review_bought_sql()`, the invoice picker's count.

## What changes for an old order that was never shipped?
- It is not held back as unpaid any more, so it can stand in To ship, as an old card order does. In a pick wave its ship-by day counts from the day it was placed.

Tests: `tests/transfer_payment_known_test.php`.
Related: docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/commerce/offline-payment-hunt.md

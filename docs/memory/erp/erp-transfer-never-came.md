---
name: erp-transfer-never-came
description: What an order says of a bank transfer that never came (Orders, View Order, Print Order, My Account): "No payment received" after a cancel, nothing on an order placed before payments were recorded
---

## What does an order cancelled before its bank transfer came say of its payment?
- "No payment received", never "Paid": an order cancelled with `orders.paid_at` 0 took no money, so none has to go back (#18623). One cancelled after its money came keeps "Paid" beside "Cancelled".

## Why does an old bank transfer order say nothing of its payment?
- `orders.paid_at` came with 2026.4.4 and no upgrade step filled it. On an order placed before the store's first recorded payment 0 means "not known": it is neither awaited nor paid, and Payment Received is not offered (#18743). The limit is the one the cancel sweep keeps (docs/memory/erp/erp-transfer-cancel-limit.md); there is no second one.

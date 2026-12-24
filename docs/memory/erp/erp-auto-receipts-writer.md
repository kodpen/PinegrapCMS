---
name: erp-auto-receipts-writer
description: What binds the part that takes an automatic receipt back when its order is refunded or cancelled (not built yet): a payment out of the same till, the receipt never edited, how the receipt is found
---

## What is built and what is not?
- Built: the setting ([[erp-auto-receipts]]) and the receipt when an order is paid ([[erp-auto-receipt-on-payment]]). Not built: taking it back.

## Which rules bind a refund and a cancel?
- Architect (2026-12-24): a refund takes back its amount by a payment out of the same till, a cancel the whole; the receipt is never edited.
- The receipt is for what the provider or the till took, never the part a gift card paid.

## How is the receipt found?
- `erp_auto_receipts_of_order($order_id)`: its id, till, account, amount, currency and ledger row; cancelled ones are left out.
- `erp_order_payment_has_receipt()` counts payments out that carry the order's id: write the refund with `order_id`, and an order given back in full reads as having no receipt.

Related: docs/memory/erp/erp-auto-receipt-on-payment.md, docs/memory/erp/erp-order-cancel-and-refund.md

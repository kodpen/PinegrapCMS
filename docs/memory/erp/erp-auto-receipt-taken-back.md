---
name: erp-auto-receipt-taken-back
description: "How a refunded or cancelled order takes its automatic receipt back out of the till: a payment out for the money that really went back, once, and the note on the ERP card"
module: order_auto_receipt
---

## How does a refund or a cancel take an automatic receipt back?
- Architect (2026-12-24): a part refund takes its amount out of the same till by a payment out, a cancel whose money goes back takes the rest. The receipt is never edited and never cancelled.
- The payment out carries the order's id and stands on the receipt's account, in its currency; it never takes more than the receipt still holds.

## Which money counts?
- Only what really went back to the buyer: no store credit, no gift card's part, no refund the provider refused, no cancel that gave nothing back.

Related: docs/memory/erp/erp-auto-receipt-on-payment.md, docs/memory/erp/erp-order-cancel-and-refund.md

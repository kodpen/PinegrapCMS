---
name: order-cancel-erp-paid-back
description: "An order's cancel counts what the ERP card's Refund of the money already paid back: no void over it, the rest left to staff by amount, nothing asked for once all went back (#24020)"
module: ecommerce, store_credit_refunds
---

## What does a cancel do with money already paid back from the ERP card?
- It counts as a refund of a part does (`order-cancel-refunded-payment.md`): a void takes no amount, so the payment is not voided and what is still owed is left to staff.

Related: docs/memory/commerce/order-cancel-refunded-payment.md, docs/memory/commerce/payment-refunds.md

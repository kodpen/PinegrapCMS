---
name: erp-auto-receipt-on-payment
description: The receipt a paid order writes by itself: when it runs, the guard that keeps one receipt for one payment, the amount, account and till, and what the order's ERP card says when none was written
---

## When does a paid order write its receipt by itself?
- When the automatic receipts are switched on (ERP Settings) and the order is marked paid, or its checkout took the payment at once. Off, or with the ERP module off, nothing is read and nothing is written.
- The guard is the payment, not the order's origin: a payment that already has a receipt gets none.

Related: docs/memory/erp/erp-auto-receipts.md, docs/memory/erp/erp-auto-receipts-writer.md

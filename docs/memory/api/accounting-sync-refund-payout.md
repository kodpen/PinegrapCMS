---
name: accounting-sync-refund-payout
description: Accounting sync, ERP on: the payout of an order's refund goes as the payment of its credit note, found through the order the payout names; what is not guessed, what the past does (#23141)
module: accounting_sync
---

## How does a refund's payout reach Xero or QuickBooks with the ERP on?
- Architect (2026-12-28): as the payment of the credit note, found through the order the payout names (`erp_cash_transactions.order_id`). Only the sync reads it so: nothing in our own books is matched or written (`erp_receipt_invoice_refusal()` still refuses money against a return invoice).

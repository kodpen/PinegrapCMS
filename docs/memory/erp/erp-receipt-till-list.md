---
name: erp-receipt-till-list
description: Record a Receipt / Record a Payment opened for an invoice lists only the tills the save would take, those kept in the invoice's currency; with none, one sentence names the way to open one
---

## Which tills does the form list when it was opened for an invoice?
- Those the save would take: `erp_receipt_till_currency_refusal()` is asked for each active till, under the condition `erp_post_receipt_check()` asks it.

Related: docs/memory/erp/erp-receipt-foreign-invoice-switch-off.md

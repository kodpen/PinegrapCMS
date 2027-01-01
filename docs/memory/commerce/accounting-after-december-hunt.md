---
name: accounting-after-december-hunt
description: Bug hunt of what QuickBooks, Xero, Paraşüt and İşbaşı are sent after December's changes: shared invoices, refunds by lines, restored orders, held deposits, settled charges, other currencies
module: accounting_sync, accounting_sync_exchange, accounting_sync_payout, accounting_sync_xero, accounting_sync_quickbooks, parasut
---

## What does this hunt ask?
- Is every invoice, receipt and refund sent once and only once, do the service's totals equal the site's to the cent, does a shared invoice go as one document, and does the log name the right order?

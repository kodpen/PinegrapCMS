---
name: erp-settlement-allocation-refusals
description: What an allocation of money to an invoice refuses beyond the amounts: a receipt cancelled meanwhile (till row lock) and a draft invoice (no open amount).
---

## What if the receipt is cancelled while it is being allocated?
- The allocation is refused ("That receipt has been cancelled."): under the till row's lock, the one `erp_receipt_cancel()` takes, it asks for the reversal row again. Before (ERP settlement bug hunt), the reversal was asked only before the transaction, so an allocation saved just after a cancel closed the invoice with money that had been turned round. Test: `tests/erp_settlement_allocate_lock_test.php`.

## Can money close a draft invoice?
- No. `erp_invoice_open_amount()` reads a draft as 0 and `erp_receipt_invoice_refusal()` (`cash.php`) refuses it with "A draft is not a document yet; issue it first." The API refused it already; Record a Receipt opened with a draft's `invoice_id` allocated the money, and deleting the draft left the allocation holding the receipt's money (ERP settlement bug hunt). Test: `tests/erp_settlement_draft_test.php`.

Related: docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-receipt-corrections-and-gift-card.md

---
name: erp-free-over-allocated
description: Money a return left on an ERP invoice: "more than the invoice asks for" on the receipt and the invoice, the button that frees it for a later invoice, what bounds it (#19117)
---

## What happens to money a return leaves on an invoice?
- Nothing by itself: the allocation stays until somebody frees it (`erp-invoice-settlement.md`). The receipt and the invoice say how much is more than the invoice asks for, and a button frees exactly that part.
- Before (#19117) the receipt read "Unallocated: 0.00" and nothing said where the money was, so a later invoice stayed overdue while the account's balance was 0.

Related: docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-open-deposit-note.md

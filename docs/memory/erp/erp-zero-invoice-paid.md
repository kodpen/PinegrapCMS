---
name: erp-zero-invoice-paid
description: An issued ERP invoice of 0 (a guarantee repair, a part given free) reads Paid from its issue, without a receipt; how older ones get right; a full return is another case
---

## Which status does an invoice of 0 have?
- Architect (2026-12-23): it owes nothing, so once issued it is `paid` by the one status rule, `erp_invoice_paid_status($paid, $due, $total)` (`includes/erp/settlement.php`). Its payment date is its own issue date, unless the document already states one.
- Before, it stayed "Issued" for good: the invoice list showed it as unpaid and the API's `open` filter (`GET /erp/invoices?open=1`) listed it as if something were owed.
- A draft and a cancelled one keep their status. An invoice whose total came down to 0 through a return is not this case: only money makes that one paid (`erp-invoice-cancel-and-open-amount.md`).

---
name: erp-zero-invoice-paid
description: An issued ERP invoice of 0 (a guarantee repair, a part given free) reads Paid from its issue, without a receipt; how older ones get right; a full return is another case
---

## Which status does an invoice of 0 have?
- Architect (2026-12-23): it owes nothing, so once issued it is `paid` by the one status rule, `erp_invoice_paid_status($paid, $due, $total)` (`includes/erp/settlement.php`). Its payment date is its own issue date, unless the document already states one (#19329).
- Before, it stayed "Issued" for good: the invoice list showed it as unpaid and the API's `open` filter (`GET /erp/invoices?open=1`) listed it as if something were owed.
- A draft and a cancelled one keep their status. An invoice whose total came down to 0 through a return is not this case: only money makes that one paid (`erp-invoice-cancel-and-open-amount.md`).

## Where is it stored?
- The status is a stored column, so no reader has a test of its own. `erp_invoice_issue_state()` gives the status and payment date at issue to both writers (`erp_invoice_from_order_locked()` for an order, `erp_invoice_issue()` for a typed one), and `erp_invoice_refresh_paid()` passes the total to the rule.
- `erp_zero_invoices_settle()`, run by the daily `erp_overdue_job.php` whether or not the reminders are on, marks paid every invoice of 0 still stored as `issued`: those from before, without a migration step. Architect (2026-12-24): one UPDATE, no event, no receipt; the site log says how many it changed, so a writer that stores one wrong is seen there after the first run.
- Overdue, aging, the open lists and the storefront go by the amount owed and never counted it.

## Is the paid event sent for it?
- No: no receipt, no cash movement and no `erp.invoice.paid`, since no payment was made. `erp.invoice.created` carries the status `paid`.

## Where does the cost of a part given free show?
- In Profit and loss only when an invoice carries the part (its line at a price of 0); stock taken down by hand is no cost. "Product Inventory Quantity Decrease" says so while the ERP is on.

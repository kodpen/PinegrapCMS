---
name: remainder-edoc-lowered
description: The kurus an invoice of several orders loses at Paraşüt is given up on the account when its e-document is issued: when it is written, what takes it back, a closed period, what does not count it
module: parasut
---

## What happens to the kurus when the e-document of a shared invoice is issued lower?
- Paraşüt takes an invoice of several orders a kuruş lower a rate where no amount reaches the rate's total ([[invoice-several-orders-edoc]]). Once the document is `accepted`, `erp_remainder_follows_edoc()` (`includes/erp/remainder.php`) closes that part of the invoice, so the customer owes what the document says.
- Before, a customer who paid the document's amount left 0.01 open: the invoice stayed part paid and none of its orders was marked paid.
- Owner (2026-12-31): the amount on the e-invoice is what is owed (`workflow/decisions-made-product-490.md`).
- Only invoices of several orders at Paraşüt. An invoice of one order keeps its payment as it is ([[prices-with-tax-parasut-kurus]]).

## What is written?
- The entry of "Close the remainder" ([[erp-close-remainder]]), with `created_by` 0: that is how it is told from a person's. The shop's limit is not asked. Its description says the e-document was issued lower, and the Settlement table shows it.
- The amount is the kuruş, at most what is open (`erp_remainder_lowered()`); an invoice paid in full gets none.
- Written once a sending: an entry since `edoc_sent_at`, taken back or not, stops another. So one a person took back is not written again by the next status question.
- In another currency its base value is at the invoice's rate; an exchange difference is posted only by what closes the invoice.

## What takes it back?
- The e-document read as cancelled, rejected, failed or gone at Paraşüt (`erp_remainder_edoc_step()`), or cancelled from here (`erp_edoc_invoice_provider_cancel()`).
- Cancelling the invoice, in the same transaction (`erp_invoice_cancel()`): it does not stand in the way as a receipt or a person's closed remainder does.
- A person, with "Take the closed remainder back".

## And in a closed period?
- The document is not held up. The Site Log gets one line, when the status changed, not at every question; the e-Document card says the kuruş are open. The next status question after the lock is lifted writes the entry.

## What if the entry closes the invoice?
- Its orders are marked paid, as with any closed remainder. So `POST /erp/invoices/{id}/edocument/refresh` asks the gift card gate first with `erp_remainder_edoc_may_give()`, what the question could give up (`docs/memory/api/api-sign-in-app-makes-no-gift-card.md`).

## Who does not count it as a payment?
- `erp_invoice_receipt_count()` and `erp_invoice_cancel_facts()` leave it out, and `erp_invoice_refresh_paid()` keeps `issued` while it is the invoice's only allocation. `paid_total` holds it, as every closed remainder.

## Tests?
- `tests/erp_remainder_test.php`, `tests/erp_invoice_cancel_reason_test.php`. Walked on a sandbox against a stand-in: issue, payment, cancel here and there, locked books. Not on a real company.

Related: docs/memory/erp/erp-close-remainder.md, docs/memory/erp/invoice-several-orders-edoc.md

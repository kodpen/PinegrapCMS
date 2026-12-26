---
name: erp-cancel-reason-on-invoice
description: The ERP invoice screen says in one sentence why Cancel is not offered and the way out; the order of the reasons, who reads which way out (#21026)
---

## Where does the sentence come from?
- `erp_invoice_cancel_reason()` (`includes/erp/invoice_cancel_reason.php`, pure), printed as `#erp_cancel_note` beside a disabled "Cancel the Document" on `edit_erp_invoice.php`. `erp_invoice_cancel_facts()` reads the allocations.
- Before, a paid or returned invoice lost its Cancel button without a word; only the locked period and the provider's refusal were told, and only while no money was on it.

## Which reason is told when several hold?
- The one that cannot be undone first, so nobody takes money off for nothing: returned in full, dated in the locked books, the provider's own refusal, partly returned, money allocated.
- Money allocated names the way out open to the reader: with the right to the tills "take its allocations off under Settlement first, or make a return invoice"; without it a return, or asking someone who has the right. An allocation dated in the locked books, or a closed remainder, has its own wording.
- A return document is never told to make a return.
- The gift card allocation the invoice posted itself does not count (`erp_invoice_receipt_count()`).

## Who sees no sentence?
- The read-only accountant (no control to explain), and a cancelled document.

## Does the POST use it?
- No: the POST keeps the refusals of `erp_invoice_cancel()` in its own words (`erp-invoice-cancel-and-open-amount.md`).

Tests: `tests/erp_invoice_cancel_reason_test.php`.

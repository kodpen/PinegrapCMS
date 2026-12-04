---
name: bug-hunt-areas-erp-credit-notes-refunds
description: The bug hunt of ERP credit notes, cancellations and the card refund by line (2026-12-04): what it fixed, what it read clean, what was left
---

## Which area was hunted?
- Putting a sale back in the ERP: Add Return (`add_erp_return.php`), `includes/erp/returns.php` (returnable lines, `erp_return_build()`, `erp_invoice_return()`, `erp_invoice_cancel()`), the return part of Edit Invoice and the card refund by line (`includes/erp/order_refund.php`, its dialog on the order screen, `erp_refund_preview`).
- Order to invoice and the outgoing e-documents were hunted before (`bug-hunt-areas-order-to-invoice.md`, `-erp-edoc-send-cancel.md`); the return form's double press in `bug-hunt-areas-order-returns.md`.

## What did the hunt fix?
- A return could be dated before the invoice it gives back, its VAT taken back in a period before the sale: refused (`erp/erp-return-quantities-and-currency.md`).
- The partial returns of a foreign-currency invoice, each converted alone, left a kuruş of its base value on the account: the last takes the rest.
- The card refund by line wrote every figure with the home currency symbol on an order charged in another currency (`erp/erp-order-cancel-and-refund.md`).
- The same dialog dropped the server's refusal of a choice; it now says why and holds the button. The Refund button was never held, not even with nothing chosen: the dialog's script looked it up before the dialog's footer existed.
- Met on the dialog and fixed: the table's panel-wide 3 rem top margin left a blank band under the text, and at 390 px four columns broke the line name mid-word; Refundable now sits under the name below `sm`, as on Add Return.
- A refused date or quantity on Add Return dropped the order it was opened from: the saved return went to the invoice, not the order's documents card.
- Tests: `tests/erp_return_hunt_test.php`, `tests/erp_order_refund_money_test.php`.

## What was read clean?
- `erp_return_build()`: 3,000 random invoices (one to three lines, VAT 0/1/10/20, withholding, second tax, discounts) returned piece by piece until empty: every line's amount, discount, VAT, withholding and second tax summed to the invoice's, no piece below zero.
- Two returns of one line, a line after a part return, the return of a cancelled invoice and a draft (refused), the period lock on the return date, the cancel of a return giving its quantities back, the account balance and paid status after a return, the full return copying the invoice.

## Which screens were opened?
- On a sandbox: the order screen's refund dialog of an order charged in EUR (nothing chosen, one line, a refused quantity) and Add Return of its invoice (form, a date before the invoice, saved back to the order), at 1440 and 390 px, light and dark: no console error, no PHP message.

## What was left?
- A refund by lines of an order without an invoice that gave back part of a line notes no taxes: the rest of the line is taxed and discounted at its rate, and can sit a kuruş from the line (`erp/erp-return-documents.md`, by design).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-return-documents.md

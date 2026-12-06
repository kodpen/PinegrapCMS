---
name: bug-hunt-areas-erp-waybills
description: The bug hunt of the ERP delivery notes (waybills.php, waybill_form.php, the four screens, the drawer, the API): the four faults fixed, what was read clean, what was left
---

## Which area was hunted?
- `erp-waybills`: `includes/erp/waybills.php`, `includes/erp/waybill_form.php`, `erp_waybills.php`, `add_erp_waybill.php`, `edit_erp_waybill.php`, `get_erp_waybill_pdf.php`, the template card on the ERP settings, the drawer and the API's note endpoints (`includes/erp/api_stock.php`). Order to invoice was hunted apart (`bug-hunt-areas-order-to-invoice.md`).

## What did the hunt fix?
- A note could be numbered for a cancelled order or a cart never checked out: New Delivery Note with `?order_id=`, the API's `order_id`, or a form opened before the order was cancelled. Only the order screen's documents card refused; the note could then never be invoiced. Now `erp_waybill_order_refusal()` (complete and exported only, the invoice writer's statuses) in the reader and in `erp_waybill_create()` before a number is taken (`erp-waybill-save-checks.md`).
- In a Turkish store a twelve-digit carrier VKN/TCKN or driver TCKN was cut to eleven digits before the length check and saved as a valid-looking number (reached through the API or a paste). `erp_waybill_id_digits()` counts the digits as typed.
- Cancelling a note whose invoice is still a draft said "invoiced, cancel or return the invoice": the screen and the API now say to delete the draft first (`erp_waybill_cancel_refusal()`).
- The drawer's address left out a recipient's country abroad, which the full page and the PDF print.

## What was read clean?
- Numbering: one number inside the transaction after every refusal, the issue date's year, cancel keeps the number.
- Stock: a note moves no stock by design; the manual note's draft invoice moves it once at issue; an order's invoice moves none.
- The form: a refused form keeps its lines and fields, quantities written back with a dot read the same in a decimal-comma store, the recipient filled from the account only when nothing was typed.
- The PDF: a kept copy for an issued note, a cancelled one drawn live with its mark, the file name made safe; the template preview takes the settings gate and token.
- Every POST passes `validate_erp_access()`, which refuses the read-only accountant.

## What was left?
- A note for a typed invoice copies the invoice's full lines even after a return invoice took part of them back; the operator corrects the quantities on the form.
- A shipment time typed as 00:00 is stored as "no time" (the column's empty value).
- Two notes for one order from two tabs at once, as `bug-hunt-areas-order-to-invoice.md` left it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-internal-waybill.md, docs/memory/erp/erp-waybill-save-checks.md

---
name: bug-hunt-areas-erp-invoice-form
description: The bug hunt of the ERP invoice form shared by a draft, a quote and a purchase order (2026-12-08): two faults fixed in invoice_form.php, what was read clean and what was left
---

## Which area was hunted?
- `includes/erp/invoice_form.php` (the cards, the line rows, the prefill, the read of a sent form, the rate box), `edit_erp_invoice_draft.php`, the editor script `assets/js/erp_invoice_editor.js`, and how `add_erp_manual_invoice.php`, `add_erp_quote.php`, `edit_erp_quote.php` and the purchase order screens call the form.
- The save and issue behind it (`invoice_manual.php`) were hunted before: `bug-hunt-areas-erp-manual-invoice.md`.

## What was fixed?
- A draft, quote or purchase order in a currency taken off the ERP's list opened with the home currency selected (the list held only enabled codes), and a plain save rewrote it in the home currency with its figures unchanged: 100 EUR became 100 TRY. With foreign currencies switched off, the save did the same without showing a Currency box.
- Now the stored code stays in the list marked "not enabled for the ERP" (`erp_invoice_form_keep_currency()`), with foreign currencies off the save keeps the stored code (`erp_invoice_form_currency()`), and the save is refused with "That currency is not enabled for the ERP." (`erp/erp-manual-invoice-issue-checks.md`).
- A purchase order whose supplier was made customer-only since showed that active account as "(Passive)": the kept option is marked Passive only when the account is passive.

## What was read clean?
- The lines: posted rows come back as typed after a refusal, a refused box keeps its value beside its error, row positions match the error's field name when rows were removed in between, the template row, the 200-line cap on both sides.
- Stored figures written back for the boxes (price at two places, quantity at four, rates at three) read back to the same values by `erp_kurus()`, `erp_quantity_in()` and `erp_fx_rate_in()`.
- The editor's totals: parsing, `multiplyUnits()`, `allocate()` and `rateTaxes()` mirror the server's helpers; a refused box prices nothing, as the save refuses it.
- The draft screen: the read-only accountant gets no save bar and a POST is refused at the gate; a failed issue rolls the save back and keeps what was typed; Delete; an issued row is sent to View invoice.
- The rate box: a stored recorded rate follows the issue date, a typed one stays, a missing rate stops an issue only.

## What was left?
- A rate typed for one currency stays when the Currency box is changed to another, by the editor's rule that a typed rate is never overwritten. A behaviour choice, not changed.
- Picking another product on a line keeps the discount the previous product's account terms put in the box. It may be the operator's own discount; not changed.
- With foreign currencies off, a foreign draft's line totals and totals preview read in the home currency (the editor names the base when the Currency box is not drawn); its save is now refused, so nothing is written in it. Left as display.
- Add Invoice's Copy of an invoice in a currency off the list opens on the home currency; it is a new document the operator checks, so it was left.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-manual-invoice-form-and-snapshot.md

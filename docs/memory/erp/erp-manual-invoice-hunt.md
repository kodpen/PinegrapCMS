---
name: erp-manual-invoice-hunt
description: The bug hunt of the ERP invoice typed by hand (PR #16167): a purchase order or late fee draft switched side, a due date left on the old account's term; what read clean, what was left
---

## Which area was hunted?
- `includes/erp/invoice_manual.php` (draft save, issue, delete, the line and header builders), `includes/erp/invoice_form.php` (reading posted lines, the rate, stored lines back into the form), `assets/js/erp_invoice_editor.js` (the preview), the screens New Invoice (`add_erp_manual_invoice.php`), Draft Invoice (`edit_erp_invoice_draft.php`) and the typed part of `edit_erp_invoice.php`.

## What did PR #16167 fix?
- A draft made from a purchase order showed the Direction box and saved as a Sales invoice: issued, it charged the supplier, took the goods out of stock, and the order (which counts only purchase invoices) never saw them come in.
- A late fee draft could become a purchase the same way, owing the customer the fee while its days still counted as charged.
- `erp_invoice_source_direction_refusal()` now refuses both on every save of a stored draft (box Direction), at issue before a number is taken, and in the API's issue rehearsal (`erp-manual-invoice-issue-checks.md`).
- A draft whose due date the payment term had worked out kept that date when the account was changed and the date was not: the next save left the old account's term on the invoice. `erp_invoice_due_date_redated()` now moves such a due date when the posted account's term gives another date, as it did for a new date; a typed due date stays.

## What was read clean?
- Totals: integer kurus through `erp_line_total()`, `erp_apply_rate()`, `erp_rate_vat()` (VAT per rate group, owner decision 2026-10-21); grand total subtracts the withholding; the issue rebuilds every figure from the stored lines; the issued screen shows the stored row; the editor's JS copies the PHP rounding and grouping.
- Number input: `erp_kurus()` (Turkish 1.234,56), `erp_quantity_in()`, `erp_typed_number_ok()` and `erp_typed_price_ok()`; negative and lettered boxes refused on their own box; array values posted as `lines[n][field][]` or as single fields counted as not given.
- Issue: status read `FOR UPDATE` and the UPDATE guarded on `status = 'draft'` (two tabs or a double press issue once); every refusal before `erp_next_number()`; period lock on the issue date; rate of the issue date when the draft has none; a passive or missing account refused; a deleted product skipped by the stock move (inner join).
- Read-only accountant and CSRF: the POST gate of `validate_erp_access()`, `validate_token_field()` on both screens; descriptions escaped on the screen and in the template.
- Stock after a Draft Invoice issue is counted when the issued invoice screen opens (`erp_stock_apply_pending()` there).

## What was left?
- A draft dated in one year and issued in the next takes a number of its date's year; numbers and dates in a series need not run together. Not decided; no fault built.
- A supplier's bill typed twice with the same supplier number is not warned about; that is a feature.

Related: docs/memory/erp/erp-manual-invoice-draft-issue.md, docs/memory/erp/erp-manual-invoice-issue-checks.md, docs/memory/workflow/bug-hunt.md

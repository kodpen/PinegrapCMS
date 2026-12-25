---
name: erp-fx-rate-typed-check
description: What an ERP Exchange Rate box takes (one number, one decimal separator), which forms ask erp_fx_rate_typed_ok() before erp_fx_rate_in(), and why amounts keep erp_typed_number_ok() (#16649)
---

## What does an Exchange Rate box take?
- One number: digits with at most one decimal separator, point or comma (`36,5123`, `36.5123`), spaces as grouping (`1 036,50`), or digits grouped by threes with the other separator and a decimal part (`1.036,50`, `1,036.50`).
- Refused with "Enter the exchange rate as a number." on the box: `1,5,0`, `1.2.3`, `12%`, `1e3`, `-35`, `abc`, a trailing or leading separator (`36,`, `,5`).
- An empty box is taken as before: the recorded rate of the document's date (erp-fx-rate-on-a-document.md).

## Where is it checked?
- `erp_fx_rate_typed_ok()` (`includes/erp/fx.php`), asked before `erp_fx_rate_in()` reads the box, in: New expense / Change the expense (`add_erp_expense.php`), Receive Payment / Make Payment (`add_erp_receipt.php`), and the invoice, quote and purchase order editors through `erp_invoice_form_read()` (`includes/erp/invoice_form.php`).
- Test: `tests/erp_fx_rate_typed_test.php` (the rule, and that each form asks it before reading).
- The invoice editor's JavaScript (`assets/js/erp_invoice_editor.js`) only fills the box from the recorded rate and never reads it as a number, so it has no twin of the check.
- The Site API's ERP routes declare `exchange_rate` as `decimal`; the router refuses what is not `is_numeric()`, so `1,5,0` never reaches them.

## With which decimal separator is a recorded rate shown?
- Read on the screen (the line under Exchange Rate on New invoice, quote and purchase order and Record a Receipt / Payment, the hint in the Rate box of Opening balances): `erp_fx_rate_text()`, the panel language's separator. With a point, 133.33333333 read as another number in Turkish (#20964, #20989).
- As the value of the box: `erp_fx_rate_out()`, always a point.

## Why not erp_typed_number_ok()?
- It was built for amounts and tax rates: any run of digits and separators with an optional `%`. `erp_fx_rate_in()` takes the last separator as the decimal one and drops the rest, so `1,5,0` was saved as 15, `1.2.3` as 12.3 and `12%` as 12, and every base figure of the document used that rate (#16649). Amounts keep their own check.

Related: docs/memory/erp/erp-expense-forms-hunt.md, docs/memory/erp/erp-fx-rate-on-a-document.md

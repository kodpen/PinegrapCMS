---
name: erp-on-behalf-hunt
description: Bug hunt of the mark "Paid on the customer's behalf" (on_behalf), 2026-12-28, from its writers to its reports: two faults fixed, what read clean, what was left
---

## What did the walk of "Paid on the customer's behalf" cover?
- The mark on a product, an expense, a category and a typed line, over the quote, the invoice, the e-document, the paper and the e-mail, to the VAT report, Profit and loss, Profitability, an order's Profit card and the accountant's file.

## What was fixed? (PR #22468)
- A repeating invoice whose unmarked line follows its product's rate billed the tax zone's rate once the product was marked (`erp-recurring-invoice-tax-rate.md`).
- The expense list counted a marked expense in "Cost to the business" and named the mark nowhere (`erp-on-behalf-reports.md`).

## What read clean?
- By reading the code: copy, convert, return and repeat of a document; a product marked or unmarked later; the product's writers (screen, bulk edit, import, API, variant set), which all leave a marked product without tax; purchase orders, quote templates, delivery notes; the expense from the bank and from an order's payment; Workspace changes.
- The whole document's discount, a foreign currency, returns and withholding in the reports have tests (`tests/erp_on_behalf_reports_test.php`).
- An order's profit is worked out again when a line's mark changes: the marked lines are part of its `basis`.

## What was left?
- The accounting sync (Xero, QuickBooks) books a marked line on the sales account: issue #22491, as it needs an account of its own.
- The e-Fatura threshold counts whole orders, marked products too: what counts there is decided (`erp-efatura-threshold.md`).

Related: docs/memory/erp/erp-on-behalf-mark.md, docs/memory/erp/erp-on-behalf-writers.md, docs/memory/erp/erp-on-behalf-reports.md

---
name: erp-on-behalf-mark
description: The mark "Paid on the customer's behalf" (on_behalf) on invoice lines, products, expenses and expense categories; whose mark counts, which side keeps its tax, what a caller without the field does
module: product_on_behalf
---

## What is the mark, and where does it stand?
- Money the store pays for its customer and passes on without earning on it (a fee, a duty, a charge). `on_behalf TINYINT(1) NOT NULL DEFAULT 0` on `erp_invoice_items`, `products` (a new line's default), `erp_expenses` and `erp_expense_categories` (a new expense's default). A quote's and a quote template's lines carry it in their JSON (#20583, PR #20636).
- One module: `includes/erp/on_behalf.php`. A new writer of a line calls `erp_on_behalf_fill_lines($lines, $stored)` before `erp_manual_lines_build()` and writes the column with `erp_on_behalf_sql()`, which is empty before the update ran.
- `erp_on_behalf_sums()` gives a document's marked and own net.

- Owner (2026-12-25, #20583): the mark stands on the line and on the product, because a fee passed on without earning on it is no sale.
- Global: no country's rule is built in and no account code assumed. E-documents do not carry the mark.

## Whose mark counts?
- The key sent: its value. No key: the mark of the stored line it stands for (`erp_on_behalf_match()`: source line key, then product and description, then product, or place and price without a product). A new line: its product's. So a caller that does not know the field neither clears nor sets it.
- A document made from stored lines says the mark outright (`erp_on_behalf_as_stored()`): the product changed later changes nothing and the agreed total stays.
- An expense without the key keeps its own; a new one takes its category's.

## Does a marked line have a tax?
- Sold (invoice, quote, template, repeating invoice): none. `erp_manual_lines_build()` takes tax, second tax and withholding off, for every writer; it never refuses the save. The API names each rate it left out in `warnings` (`erp_on_behalf_dropped()`: invoice, quote, quote template, a quote proposed in the Workspace); the order routes take no rate a line. A new API route that takes sales lines notes it before `api_dry_run_stop()`.
- Bought (purchase invoice, purchase order) or an expense: the tax the supplier charged, exactly as typed, because the paper has to equal the supplier's. The builder is told the side: `erp_manual_lines_build($lines, $step, 'purchase')`. What was paid on is the whole amount, tax included.
- That tax is never deductible. `erp_vat_add_document()` puts it in the bucket's `on_behalf` part; the VAT report and the accountant's pack leave it out of input tax. API: `on_behalf_tax` of the kind. Withholding on such a line stays declared.
- A marked expense is stored with `tax_deductible` 0 whatever was sent; taking the mark off does not switch it back.

## What does the mark do to a product?
- It sets it to no tax: `taxable` 0, no `tax_rate`, standard `tax_class` (`includes/fn/product_on_behalf.php`). A tax sent while the mark is on is dropped, and the API says so in `warnings`. Taking the mark off does not bring the old rate back. So the checkout charges none without a rule of its own.
- A new writer of a product's tax or mark calls `pg_products_on_behalf_untax($ids)` after its write.

## A shop order's invoice?
- A line is marked only when its product is and the order charged no tax on it: the invoice has to come to what the customer paid (an order placed before the product was marked). Shipping, surcharges and fees have no product and are never marked.

## A repeating expense?
- `erp_expense_recurrences` has no column: the next expense takes the mark of the last one written, else of the first, else of the category. A category switched later does not reach a running repeat.

## Which writer does what?
- `erp-on-behalf-writers.md`. Screens: `erp-on-behalf-screens.md`; reports: `erp-on-behalf-reports.md`; paper: `erp-on-behalf-paper.md`.

---
name: erp-on-behalf-mark
description: The mark "Paid on the customer's behalf" (on_behalf) on invoice lines, products, expenses and expense categories; whose mark counts, why a marked line has no tax, what a caller without the field does
---

## What is the mark, and where does it stand?
- Money the store pays for its customer and passes on without earning on it (a fee, a duty, a charge). `on_behalf TINYINT(1) NOT NULL DEFAULT 0` on `erp_invoice_items`, `products` (a new line's default), `erp_expenses` and `erp_expense_categories` (a new expense's default). A quote's and a quote template's lines carry it in their JSON (#20583, PR #20636).
- One module: `includes/erp/on_behalf.php`. A new writer of a line calls `erp_on_behalf_fill_lines($lines, $stored)` before `erp_manual_lines_build()` and writes the column with `erp_on_behalf_sql()`, which is empty before the update ran.
- `erp_on_behalf_sums()` gives a document's marked and own net.

## Whose mark counts?
- The key sent: its value. No key: the mark of the stored line it stands for (`erp_on_behalf_match()`: source line key, then product and description, then product, or place and price without a product). A new line: its product's. So a caller that does not know the field neither clears nor sets it.
- A document made from stored lines says the mark outright (`erp_on_behalf_as_stored()`): the product changed later changes nothing and the agreed total stays.
- An expense without the key keeps its own; a new one takes its category's.

## Why has a marked line no tax?
- The tax on the original charge is the customer's. `erp_manual_lines_build()` takes tax, second tax and withholding off a marked line, for every writer; it never refuses the save.
- A purchase line of a marked product carries no tax either: the price typed has to include it.
- An expense keeps the tax its receipt prints, and `tax_deductible` is not touched by the mark.

## A shop order's invoice?
- A line is marked only when its product is and the order charged no tax on it: the invoice has to come to what the customer paid. Shipping, surcharges and fees have no product and are never marked.

## A repeating expense?
- `erp_expense_recurrences` has no column: the next expense takes the mark of the last one written, else of the first, else of the category. A category switched later does not reach a running repeat.

## Which writer does what?
- `erp-on-behalf-writers.md`.

---
name: erp-free-invoice-lines
description: An ERP sales invoice with a line at 0.00 (an empty price, a typed 0) is issued only after a yes that names the lines: every door, the API's 409, repeats (#21163)
---

## When does issuing an invoice ask about a line at 0.00?
- A sales invoice typed in the ERP whose line comes to 0.00 before its discounts. The lines are named and asked about once, then the invoice is issued as it stands: a part given free stays possible (`erp-zero-invoice-paid.md`).
- Before, a product picked in another currency came with an empty price box (`erp-line-price-follows-shop.md`) and "Issue the Invoice" billed it at 0.00: number taken, read Paid, stock down.
- A typed 0 is asked about too: a price of 0 is the only way a line says it is free, and a stored draft keeps 0 for both. The New Invoice form still knows an empty box and says "No price entered"; elsewhere it says "Priced at 0".
- A line with a price and a discount of 100% is not asked about: the discount says it.

## Where is it decided?
- `erp_free_lines()` (`includes/erp/invoice_free_lines.php`) names the lines, for every door. `erp_invoice_issue()` refuses before a number is taken, code `free_lines`, unless its third argument is `true` or the key of exactly these lines (`erp_free_lines_key()`: product, quantity, order). A new door that forgets to ask is refused, not let through.
- The file is loaded by those who call it (`require_once`), not by `bootstrap.php`.

## Which doors ask?
| Door | Without the yes |
|---|---|
| New Invoice, Draft Invoice: "Issue the Invoice" | the form comes back as typed, a warning names the lines and the confirm dialog asks; without JavaScript a second press of the button is the yes |
| Repeat this invoice, "Issued straight away" | the same, on the card |
| `POST /erp/invoices/{id}/issue` and its MCP tool | 409 `invoice_free_lines`, field `confirm_free_lines`; a dry run too |
| `POST /erp/invoices/{id}/recurrence` with `mode` `issue` | the same 409 |
| A repeat's run | nobody to ask: see below |

- The yes carries the key: lines changed meanwhile are asked about again.
- Not asked: a purchase invoice, a quote, a draft being saved, a repeat that writes drafts (the draft asks when it is issued), an order's invoice.

## What does a repeat's run do with such a line?
- It issues the invoice, as before. A repeat started with the yes keeps it (`free_lines` in `form_data`) and says nothing; one started before the question existed names the lines on the repeat (`last_error`, shown on the invoice's card and on Repeating invoices) each time it writes.

Tests: `tests/erp_invoice_free_lines_test.php`, `tests/erp_invoice_repeats_run_test.php`.

Related: docs/memory/erp/erp-manual-invoice-draft-issue.md, docs/memory/erp/erp-recurring-documents.md, docs/memory/commerce/refund-money-used-elsewhere.md

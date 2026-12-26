---
name: paid-on-behalf
description: Plan (issue #20583): money a firm pays for its customer and passes on (a fee, a duty) is marked on the line, the product and the expense and leaves sales and costs; steps PO1-PO4
---

## What is built, and why?
- A lawyer puts the court fee on the invoice, a customs agent the duty: paid for the customer and passed on without earning on it. Profit and loss counted such lines as sales.
- Owner (2026-12-25, issue #20583): yes, the mark stands on the line and on the product.

## Which rules does every step keep?
1. Columns, four, all `on_behalf TINYINT(1) NOT NULL DEFAULT 0`: `erp_invoice_items`, `products` (the line's default), `erp_expenses`, `erp_expense_categories` (the expense's default, as `tax_deductible` stands on both). A quote's line and a quote template's carry it in their JSON: no column.
2. The label is "Paid on the customer's behalf", with one help sentence.
3. A line takes the product's mark when it is made and keeps its own from then on. A shop order's line is read through the invoice line made from it; an order without one, by the product as it is now (as `erp_profit_gift_card_products()`) and only where the order charged no tax on the line.
4. Profit and loss, Profitability and an order's Profit card leave a marked line out of sales and a marked purchase line or expense out of costs, and show one row for them: invoiced, paid on, still to pay on. Paid on is the paying side's amount WITH its tax. Paid on before it is invoiced: the row says it is paid ahead, never a bare minus sign.
5. A marked sales line carries no tax. A marked purchase line or expense keeps its supplier's tax as typed; it is never deductible. A marked product is set to no tax. The VAT report shows marked lines apart, not among sales at 0%, and a marked expense's tax not as a cost.
6. The paper (invoice, quote, their PDF and e-mail) groups marked lines under a subtotal of their own with the label; the document's total is unchanged. E-documents stay as they are.
7. The API's invoice, quote, product, expense and expense category resources, the MCP tools and the Workspace kinds read and write the field; imports and copies that name columns carry it.
8. Global first: no country's rule is built in and no account code is assumed.

## Which steps? (claim as `[plan:paid-on-behalf] PO1 — …`)
- **PO1** (M) The four columns (they came with the schema batch, #21213), the module `includes/erp/on_behalf.php` and every writer of a line, the API, MCP and Workspace kinds: rules 1, 3, 5 (server side, input tax included) and 7.

- **PO2** (M) after PO1: the entry screens. Files: `includes/erp/invoice_form.php`, `assets/js/erp_invoice_editor.js`, `add_erp_expense.php`, `edit_erp_expense.php`, `erp_expense_categories.php`, `add_product.php`, `edit_product.php`.

- **PO3** (M) after PO1: the reports, rule 4 and what rule 5 shows (`on_behalf` of `erp_vat_bucket()`, `on_behalf_tax` of a kind). Files: `includes/erp/profit.php`, `profitability.php`, `profit_costless.php`, `order_profit.php`, `order_profit_returns.php`, `order_profit_view.php`, `vat_report.php`, `accountant.php`, `api_reports.php`, `erp_profit.php`, `erp_profitability.php`, `erp_vat_report.php`.

- **PO4** (S) after PO1: the paper, rule 6. Files: `includes/erp/document.php`, `includes/erp/templates/invoice_default.html`, `includes/erp/mail.php` and the document functions of `includes/erp/quotes.php` (`erp_quote_document_source()`, `erp_quote_mail_html()`).

- PO2, PO3 and PO4 go side by side: no file stands in two lists. The last one that lands moves the lasting lines to `docs/memory/erp/`, deletes this plan and carries `Fixes #20583`.

## How is each screen put together?
- A line: a switch in its own row of the invoice, quote and purchase editors. On a sale the row's tax boxes go to none and a sentence says why; a purchase keeps them.
- A product: a switch beside its tax fields, which show none while it is on, with a sentence. An expense and its category: a switch beside "Tax taken back", which it switches off.
- Profit and loss: one row under the sales, with the three figures of rule 4 (PO3).

---
name: no-tax-charged-invoice
description: "The mark erp_invoices.no_tax_charged: an invoice issued while the shop charges no tax names no VAT on its screen, print, PDF and mail; when it is set, who copies it, what never carries it (#23224)"
---

## When does an invoice speak of no VAT?
- When it carries `erp_invoices.no_tax_charged` = 1: issued while Commerce > Tax was off and every line was without tax. Today's setting never decides an invoice already issued.
- Rule: `erp_no_tax_charged_at_issue()` in `includes/erp/document_taxes.php`; reader `erp_no_tax_charged($invoice)`. Without the column nothing is written and nothing changes.

## Who writes the mark?
- `erp_invoice_from_order_locked()`: every order's invoice, a counter sale and a subscription renewal too.
- `erp_invoice_issue()`: an invoice written by hand, a recurring one, the API's; sales only, never a supplier's bill.
- `erp_invoice_return()` copies its invoice's. A draft has none, so its preview still draws the VAT column.

## What never carries it?
- A store with Turkish documents (`erp_turkish_features()`); an invoice issued before the column.
- A line with a rate, a tax or an exemption code, an order line with a `tax_reason`, an order whose note says why no tax was charged (reverse charge): those are sales under VAT.

## What does the paper do with it?
- `erp_document_data_without_tax()` empties every tax placeholder and sets `invoice.no_tax_charged`; the built-in template leaves the base, rate and VAT columns and the VAT row out, and prints one total where the subtotal is the same sum (`totals.is_subtotal_total`).
- A template the shop saved keeps its columns, empty and without a heading. A word its owner typed ("VAT") stays.
- The invoice screen and the quick look ask the reader themselves. A PDF kept at issue is not drawn again.

Related: docs/memory/commerce/tax-row-placed-order.md, docs/memory/erp/erp-invoice-document-pdf.md

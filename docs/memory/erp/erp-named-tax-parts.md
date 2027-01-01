---
name: erp-named-tax-parts
description: How an ERP invoice, made from an order or typed by hand, names its taxes (GST + QST, CGST + SGST): erp_invoice_tax_parts, its one module, returns, papers, export and API
---

## Where does an ERP document keep the names of its taxes?
- In `erp_invoice_tax_parts`, one row a name for each taxed line: `name`, `rate`, `amount` (hundredths), `position`. An order's shipping and charges are lines of the invoice, so every row has an `invoice_item_id`. Why a table: a line has room for two taxes and both names are the site's (`config.erp_tax_name`, `erp_tax2_name`); reading `order_tax_parts` at print time would lose the names, since a deleted order takes its rows along and its invoice stays.
- Owner (2026-12-25, poll 540): `workflow/decisions-made-schema-120.md`. The table came with the schema batch #21213.
- `includes/erp/document_taxes.php` alone reads and writes it, loaded where it is asked. Nothing in it needs an order behind the document.

## What is written, and when?
- `erp_invoice_from_order_locked()` writes the rows in the invoice's transaction (`erp_order_invoice_taxes()`): a line of goods takes the names of its order line, a charge those of the goods at its rate, as `pg_order_charge_tax_parts()` gives the order. A line taxed in a zone without names, beside named ones, has one row with an empty name.
- A line's rows add up to its `tax_total`. `tax_total`, `tax2_*`, the totals and the ledger do not change.
- A return takes each name's share of what the parent line's names still hold (`erp_return_line_taxes()`): pieces add up to the line, also when a return between them was cancelled.
- A typed document, its copy and its repeat: `erp-named-tax-parts-typed.md`. No old document is rewritten. A document without rows prints its one tax line, and so do its returns.

## Where are the names shown?
- `erp_document_tax_rows()` gives the rows for the invoice screen, the drawer, print and PDF: one a name and rate, the whole tax under them when there are two or more. The words are the order's own (`pg_tax_line_name()`, `commerce/tax-named-parts-shown.md`): "GST 5%", and "Other tax 13%" last for a part without a name. Parts that do not come to the document's tax are not shown.
- The template: `totals.taxes` (`tax_label`, `tax_amount`) and `totals.has_one_tax`. A template the shop saved keeps its one line, `totals.tax_total`.
- Invoices CSV: a last column "Taxes by name" ("GST 5%: 4.50; QST 9.975%: 8.98"), only once a document of the site has names. API: `tax_lines` on the invoice and on each line, as on an order (`name` null for "Other tax"), an empty list without names.
- Xero, QuickBooks, Paraşüt and an e-document never read the names; `tests/erp_document_taxes_test.php` refuses a file of theirs that asks for them. What they are sent was the same before and after on seven kinds of order. `tests/erp_document_taxes_edoc_test.php` holds what Paraşüt (invoice, e-Fatura and e-Arşiv request) and İşbaşı are given for a Turkish order, byte for byte; Pinegrap builds no UBL itself.

## What happens to the rows?
- Cancelled document: kept with its lines, so its paper still names them. Deleted draft, or a draft saved again: removed with the lines. Deleted order: the invoice keeps its own.
- Erasing a person leaves them: they hold no personal data.

Related: docs/memory/erp/erp-named-tax-parts-typed.md, docs/memory/commerce/tax-named-parts.md, docs/memory/erp/erp-tax-names-zones-and-second-tax.md, docs/memory/erp/erp-order-charges-vat.md

---
name: no-tax-charged-invoice
description: "The mark erp_invoices.no_tax_charged: an invoice issued while the shop charges no tax names no VAT on its screen, print, PDF and mail; when it is set, who copies it, what never carries it (#23224)"
---

## When does an invoice speak of no VAT?
- When it carries `erp_invoices.no_tax_charged` = 1: issued while Commerce > Tax was off and every line was without tax. Today's setting never decides an invoice already issued.

---
name: erp-named-tax-parts
description: How an ERP document made from an order names the order's taxes (GST + QST, CGST + SGST), and what a document can hold on its own
---

## Where does an ERP document keep the names of its taxes?
- It has no column for them: a line holds `tax_rate` and one second tax (`tax2_rate`, `tax2_amount`), and both names are the site's (`config.erp_tax_name`, `config.erp_tax2_name`), not the document's. The names and rates an order was charged under are in `order_tax_parts` (`fn/tax_parts.php`, `fn/tax_parts_order.php`).

Related: docs/memory/plans/named-tax-parts.md, docs/memory/erp/erp-tax-names-zones-and-second-tax.md

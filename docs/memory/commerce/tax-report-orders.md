---
name: tax-report-orders
description: The Tax Report (Commerce, tax_report.php): tax charged and given back over the orders by country, tax name and rate, for GST and QST returns; which orders, which day a refund stands on, CSV
---

## What does the Tax Report show?
- One row for each country, tax name and rate ("GST 5 %", "QST 9.975 %"): taxable amount, tax, tax given back, what is left. For a shop that writes no ERP document; the ERP's own report counts documents and the One-Stop Shop Report is for EU member states.
- An order keeps no zone, so there is no zone column: the country is the one its lines keep, else the order's address.
- Which orders, which day and which currency: as the One-Stop Shop Report counts them (`tax-oss-report.md`).

Related: docs/memory/commerce/tax-named-parts.md, docs/memory/commerce/tax-named-parts-doors.md, docs/memory/commerce/tax-oss-report.md

---
name: erp-vat-report-by-name
description: ERP VAT report by tax name (GST + QST, CGST + SGST): the second table under By rate, where its figures come from, the line for taxes without a name, its CSV section and API field
---

## Where does the ERP VAT report show each tax by its name?
- In a table of its own under By rate, sales side only, read from the names each invoice keeps (`erp_invoice_tax_parts`). The two tables add up to the same tax.

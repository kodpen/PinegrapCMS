---
name: buyer-pays-no-tax-hunt
description: Bug hunt of a buyer who pays no tax (2026-12-24): exemption certificate, reseller, reverse charge, export, a lost exemption, from the product page to the credit note; what was fixed, what read clean
module: vat_checkout
---

## What did the hunt follow?
- A US shop in dollars and an EU shop in euro whose prices include tax: a school with an exemption certificate, a reseller, an EU company with a valid VAT number, a private buyer outside the tax area, a buyer who loses the exemption between two orders. From the product page to the refund, the ERP invoice, the reports and the API.

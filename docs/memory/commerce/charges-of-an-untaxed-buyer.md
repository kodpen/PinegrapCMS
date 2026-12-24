---
name: charges-of-an-untaxed-buyer
description: The shipping, the surcharge and the instalment charge of a buyer who pays no tax are charged without the tax they hold: who, at which rate, and which places ask for the amount (#19881)
---

## What does a buyer who pays no tax pay for the shipping and the surcharges?
- Where the charges hold tax (`pg_order_charges_taxed()`), the amount without it: what the invoice of a buyer in the shop's own country shows as that charge's net for the same goods (8.40 becomes 7.06 at 19%).

Related: docs/memory/commerce/shop-own-tax-rate.md, docs/memory/erp/erp-order-charges-vat.md, docs/memory/commerce/buyer-pays-no-tax-hunt.md

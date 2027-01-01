---
name: erp-charges-vat-goods-free
description: The VAT of the shipping and surcharges when a discount takes the goods whole: shared by the goods' amounts before the discount, from which order on (#24277)
module: charges_untaxed
---

## What VAT does the shipping hold when a discount takes the goods whole?
- Architect (2027-01-01): that of the goods. The charges are a price that goes along with the goods and take their rate; when nothing is left after the discount they are shared between the rates by the goods' amounts before it.

Related: docs/memory/erp/erp-order-charges-vat.md, docs/memory/erp/erp-shipping-vat-sent-lines.md
